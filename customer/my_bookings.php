<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/mail.php";

/* Ensure final_payment_status exists on bookings */
$chk_final_pay = mysqli_query($conn, "SHOW COLUMNS FROM bookings LIKE 'final_payment_status'");
if ($chk_final_pay && mysqli_num_rows($chk_final_pay) === 0) {
    @mysqli_query($conn, "ALTER TABLE bookings ADD COLUMN final_payment_status ENUM('pending', 'customer_paid', 'completed') NOT NULL DEFAULT 'pending' AFTER final_price, ADD COLUMN final_paid_at DATETIME DEFAULT NULL AFTER final_payment_status, ADD COLUMN final_received_at DATETIME DEFAULT NULL AFTER final_paid_at");
}

/* Check login */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "customer") {
    header("Location: ../login.php");
    exit;
}

$customer_id = (int)$_SESSION["user_id"];
$customer_name = $_SESSION["name"] ?? "Customer";
$message = "";
$message_type = "info";

/* =========================================================
   CANCEL BOOKING ACTION
========================================================= */
if (isset($_GET["cancel"])) {
    $cancel_id = intval($_GET["cancel"]);
    $c_stmt = mysqli_prepare($conn, "UPDATE bookings SET status = 'cancelled' WHERE id = ? AND customer_id = ? AND status IN ('pending', 'quote_sent')");
    mysqli_stmt_bind_param($c_stmt, "ii", $cancel_id, $customer_id);
    if (mysqli_stmt_execute($c_stmt) && mysqli_stmt_affected_rows($c_stmt) > 0) {
        $message = "Booking #{$cancel_id} has been cancelled.";
        $message_type = "success";
    } else {
        $message = "Could not cancel booking. Only pending or quoted bookings can be cancelled.";
        $message_type = "error";
    }
    mysqli_stmt_close($c_stmt);
}

/* =========================================================
   ACCEPT / DECLINE QUOTE (FINAL BOOKING INITIATION)
========================================================= */
if (isset($_GET["accept_quote"])) {
    $acc_id = intval($_GET["accept_quote"]);
    $a_stmt = mysqli_prepare($conn, "UPDATE bookings SET status = 'accepted' WHERE id = ? AND customer_id = ? AND status = 'quote_sent'");
    mysqli_stmt_bind_param($a_stmt, "ii", $acc_id, $customer_id);
    if (mysqli_stmt_execute($a_stmt) && mysqli_stmt_affected_rows($a_stmt) > 0) {
        $message = "Final price quote accepted! Your Final Booking for #{$acc_id} has been confirmed. Please proceed with the 40% advance deposit.";
        $message_type = "success";
    } else {
        $message = "Could not accept quote. The quote may no longer be available.";
        $message_type = "error";
    }
    mysqli_stmt_close($a_stmt);
}

if (isset($_GET["decline_quote"])) {
    $dec_id = intval($_GET["decline_quote"]);
    $d_stmt = mysqli_prepare($conn, "UPDATE bookings SET status = 'cancelled' WHERE id = ? AND customer_id = ? AND status = 'quote_sent'");
    mysqli_stmt_bind_param($d_stmt, "ii", $dec_id, $customer_id);
    if (mysqli_stmt_execute($d_stmt) && mysqli_stmt_affected_rows($d_stmt) > 0) {
        $message = "Quote for Booking #{$dec_id} has been declined and cancelled.";
        $message_type = "info";
    } else {
        $message = "Could not decline quote.";
        $message_type = "error";
    }
    mysqli_stmt_close($d_stmt);
}

/* =========================================================
   MARK ADVANCE PAYMENT AS SENT (40% ADVANCE)
========================================================= */
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["mark_paid"])) {
    $booking_id = intval($_POST["booking_id"] ?? 0);

    // Verify booking is accepted, has agreed final quote, and belongs to customer
    $v_stmt = mysqli_prepare($conn, "
        SELECT b.id, b.provider_id, b.final_price, b.booking_date, s.service_name, s.price, s.min_price,
               u.name AS provider_name, u.email AS provider_email
        FROM bookings b 
        INNER JOIN services s ON b.service_id = s.id 
        INNER JOIN provider_profiles pp ON b.provider_id = pp.id
        INNER JOIN users u ON pp.user_id = u.id
        WHERE b.id = ? AND b.customer_id = ? AND b.status = 'accepted' AND b.final_price > 0
    ");
    mysqli_stmt_bind_param($v_stmt, "ii", $booking_id, $customer_id);
    mysqli_stmt_execute($v_stmt);
    $v_booking = mysqli_fetch_assoc(mysqli_stmt_get_result($v_stmt));
    mysqli_stmt_close($v_stmt);

    if (!$v_booking) {
        $message = "Invalid booking, or provider has not sent their final price quote yet.";
        $message_type = "error";
    } else {
        // Check if payment is already confirmed or exists
        $chk_pay = mysqli_prepare($conn, "SELECT id, payment_status FROM payments WHERE booking_id = ? LIMIT 1");
        mysqli_stmt_bind_param($chk_pay, "i", $booking_id);
        mysqli_stmt_execute($chk_pay);
        $pay_row = mysqli_fetch_assoc(mysqli_stmt_get_result($chk_pay));
        mysqli_stmt_close($chk_pay);

        if ($pay_row && ($pay_row["payment_status"] === "provider_received" || $pay_row["payment_status"] === "completed")) {
            $message = "Payment for Booking #{$booking_id} has already been verified and confirmed by the provider.";
            $message_type = "info";
        } else {
            $prov_id = (int)$v_booking["provider_id"];
            // Strictly 40% advance based on agreed final price quote
            $total_cost = (float)$v_booking["final_price"];
            $amt = round(($total_cost * 40) / 100, 2);

            if ($pay_row) {
                // UPDATE existing record to customer_paid with 40% advance amount
                $pay_stmt = mysqli_prepare($conn, "
                    UPDATE payments 
                    SET amount = ?, payment_status = 'customer_paid', customer_paid_at = NOW()
                    WHERE id = ?
                ");
                mysqli_stmt_bind_param($pay_stmt, "di", $amt, $pay_row["id"]);
            } else {
                // INSERT new payment record as customer_paid with 40% advance amount
                $pay_stmt = mysqli_prepare($conn, "
                    INSERT INTO payments (booking_id, customer_id, provider_id, amount, payment_status, customer_paid_at)
                    VALUES (?, ?, ?, ?, 'customer_paid', NOW())
                    ON DUPLICATE KEY UPDATE amount = VALUES(amount), payment_status = 'customer_paid', customer_paid_at = NOW()
                ");
                mysqli_stmt_bind_param($pay_stmt, "iiid", $booking_id, $customer_id, $prov_id, $amt);
            }

            if (mysqli_stmt_execute($pay_stmt)) {
                $message = "40% advance payment (₹" . number_format($amt, 0) . ") marked as paid for Booking #{$booking_id}! The provider has been notified via email to verify receipt and confirm.";
                $message_type = "success";

                // Send email notification to Provider
                if (!empty($v_booking["provider_email"])) {
                    $p_name = $v_booking["provider_name"];
                    $p_email = $v_booking["provider_email"];
                    $s_name = $v_booking["service_name"];
                    $b_date = !empty($v_booking["booking_date"]) ? date("F j, Y", strtotime($v_booking["booking_date"])) : "Scheduled Date";
                    $c_name = $_SESSION["name"] ?? "Client";

                    $mail_subj = "[CaptureHub] 40% Advance Payment Transferred: Booking #{$booking_id} ({$s_name})";
                    $mail_heading = "40% Advance Payment Transferred by Client";
                    $mail_html = '
                    <p class="paragraph">Dear <strong>' . htmlspecialchars($p_name) . '</strong>,</p>
                    <p class="paragraph">
                        Your client <strong>' . htmlspecialchars($c_name) . '</strong> has marked the <strong>40% advance deposit (₹' . number_format($amt, 2) . ')</strong> as paid for Booking <strong>#' . $booking_id . ' (' . htmlspecialchars($s_name) . ')</strong>.
                    </p>

                    <!-- BOOKING & PAYMENT SUMMARY CARD -->
                    <table width="100%" cellpadding="0" cellspacing="0" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin: 20px 0; overflow: hidden;">
                        <tr>
                            <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; font-size: 12px; color: #64748b; font-weight: 700; text-transform: uppercase;">
                                Booking Details
                            </td>
                            <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; text-align: right; font-size: 12px; color: #0284c7; font-weight: 800;">
                                Booking #' . $booking_id . '
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Client Name:</td>
                            <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">' . htmlspecialchars($c_name) . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Service:</td>
                            <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">' . htmlspecialchars($s_name) . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Shoot Date:</td>
                            <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 600; color: #0f172a;">' . htmlspecialchars($b_date) . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Agreed Total Price:</td>
                            <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">₹' . number_format($total_cost, 2) . '</td>
                        </tr>
                        <tr style="background: #f0fdf4;">
                            <td style="padding: 14px 18px; font-size: 14px; font-weight: 800; color: #166534; border-top: 1px solid #bbf7d0;">
                                40% Advance Transferred:
                            </td>
                            <td style="padding: 14px 18px; text-align: right; font-size: 17px; font-weight: 800; color: #166534; border-top: 1px solid #bbf7d0;">
                                ₹' . number_format($amt, 2) . '
                            </td>
                        </tr>
                    </table>

                    <!-- ACTION INSTRUCTION -->
                    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 18px 20px; margin: 20px 0;">
                        <div style="font-size: 14px; font-weight: 800; color: #1e40af; margin-bottom: 6px;">
                            Action Required: Verify & Confirm Receipt
                        </div>
                        <p style="font-size: 13px; color: #1e3a8a; margin: 0; line-height: 1.5;">
                            Please check your UPI / bank account to verify receipt of the <strong>₹' . number_format($amt, 2) . '</strong> deposit. Once verified, click the button below to confirm the payment and officially secure the booking in your calendar.
                        </p>
                    </div>';

                    $provider_bookings_url = get_app_base_url() . "/provider/bookings.php";
                    $email_content = get_app_email_template("40% Advance Sent | CaptureHub", $mail_heading, $mail_html, "Verify & Confirm Booking", $provider_bookings_url);
                    try {
                        @send_app_mail($p_email, $p_name, $mail_subj, $email_content);
                    } catch (\Throwable $t) {}
                }
            } else {
                $message = "Failed to update payment status in database.";
                $message_type = "error";
            }
            mysqli_stmt_close($pay_stmt);
        }
    }
}

/* =========================================================
   60% BALANCE PAYMENT DONE ACTION (TRIGGERED WHEN SERVICE COMPLETED)
========================================================= */
if (isset($_GET["action"]) && $_GET["action"] === "pay_60" && isset($_GET["id"])) {
    $pay_60_id = intval($_GET["id"]);

    // Verify booking is completed and belongs to customer
    $p60_stmt = mysqli_prepare($conn, "
        UPDATE bookings 
        SET final_payment_status = 'customer_paid', final_paid_at = NOW() 
        WHERE id = ? AND customer_id = ? AND status = 'completed' AND (final_payment_status = 'pending' OR final_payment_status IS NULL)
    ");
    mysqli_stmt_bind_param($p60_stmt, "ii", $pay_60_id, $customer_id);
    if (mysqli_stmt_execute($p60_stmt) && mysqli_stmt_affected_rows($p60_stmt) > 0) {
        $message = "60% final balance payment marked as Sent for Booking #{$pay_60_id}! The provider has been notified via email to verify receipt and finalize.";
        $message_type = "success";

        // Fetch provider and booking details to send 60% payment notification email
        $dt_stmt = mysqli_prepare($conn, "
            SELECT b.id, b.final_price, b.booking_date, s.service_name, s.price AS base_price,
                   pu.name AS provider_name, pu.email AS provider_email
            FROM bookings b
            INNER JOIN services s ON b.service_id = s.id
            INNER JOIN provider_profiles pp ON b.provider_id = pp.id
            INNER JOIN users pu ON pp.user_id = pu.id
            WHERE b.id = ? AND b.customer_id = ?
            LIMIT 1
        ");
        if ($dt_stmt) {
            mysqli_stmt_bind_param($dt_stmt, "ii", $pay_60_id, $customer_id);
            mysqli_stmt_execute($dt_stmt);
            $p60_info = mysqli_fetch_assoc(mysqli_stmt_get_result($dt_stmt));
            mysqli_stmt_close($dt_stmt);

            if ($p60_info && !empty($p60_info["provider_email"])) {
                $p_name = $p60_info["provider_name"];
                $p_email = $p60_info["provider_email"];
                $s_name = $p60_info["service_name"];
                $c_name = $_SESSION["name"] ?? "Client";
                $total_price = ($p60_info["final_price"] > 0) ? (float)$p60_info["final_price"] : (float)$p60_info["base_price"];
                $rem_balance = round($total_price * 0.60, 2);

                $mail_subj = "[CaptureHub] 60% Balance Payment Sent: Booking #{$pay_60_id} ({$s_name})";
                $mail_heading = "60% Final Balance Payment Sent";
                $mail_html = '
                <p class="paragraph">Dear <strong>' . htmlspecialchars($p_name) . '</strong>,</p>
                <p class="paragraph">
                    Your client <strong>' . htmlspecialchars($c_name) . '</strong> has marked the remaining <strong>60% final balance of ₹' . number_format($rem_balance, 2) . '</strong> as paid for completed Booking <strong>#' . $pay_60_id . ' (' . htmlspecialchars($s_name) . ')</strong>.
                </p>

                <!-- PAYMENT SUMMARY CARD -->
                <table width="100%" cellpadding="0" cellspacing="0" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin: 20px 0; overflow: hidden;">
                    <tr>
                        <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; font-size: 12px; color: #64748b; font-weight: 700; text-transform: uppercase;">
                            Payment Summary
                        </td>
                        <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; text-align: right; font-size: 12px; color: #0284c7; font-weight: 800;">
                            Booking #' . $pay_60_id . '
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Client:</td>
                        <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">' . htmlspecialchars($c_name) . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Service:</td>
                        <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">' . htmlspecialchars($s_name) . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Agreed Total Price:</td>
                        <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">₹' . number_format($total_price, 2) . '</td>
                    </tr>
                    <tr style="background: #eff6ff;">
                        <td style="padding: 14px 18px; font-size: 14px; font-weight: 800; color: #1e40af; border-top: 1px solid #bfdbfe;">
                            60% Final Balance Transferred:
                        </td>
                        <td style="padding: 14px 18px; text-align: right; font-size: 17px; font-weight: 800; color: #1e40af; border-top: 1px solid #bfdbfe;">
                            ₹' . number_format($rem_balance, 2) . '
                        </td>
                    </tr>
                </table>

                <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 18px 20px; margin: 20px 0;">
                    <div style="font-size: 14px; font-weight: 800; color: #1e40af; margin-bottom: 6px;">
                        Action Required: Verify & Confirm Receipt
                    </div>
                    <p style="font-size: 13px; color: #1e3a8a; margin: 0; line-height: 1.5;">
                        Please check your UPI / bank account to verify receipt of the final <strong>₹' . number_format($rem_balance, 2) . '</strong> transfer. Once verified, click the button below to confirm receipt and mark this booking 100% completed and settled.
                    </p>
                </div>';

                $provider_bookings_url = get_app_base_url() . "/provider/bookings.php";
                $email_content = get_app_email_template("60% Balance Paid | CaptureHub", $mail_heading, $mail_html, "Verify & Confirm 60% Balance", $provider_bookings_url);
                try {
                    @send_app_mail($p_email, $p_name, $mail_subj, $email_content);
                } catch (\Throwable $t) {}
            }
        }
    } else {
        $message = "Could not update 60% payment status. The payment may already be marked as sent or completed.";
        $message_type = "info";
    }
    mysqli_stmt_close($p60_stmt);
}

/* =========================================================
   FILTERS & BOOKINGS QUERY
========================================================= */
$search = trim($_GET["search"] ?? "");
$status_filter = trim($_GET["status"] ?? "");
$clean_search = ltrim($search, '#');
$status_search = strtolower(str_replace(' ', '_', $search));

$query = "
    SELECT 
        b.id,
        b.booking_date,
        b.status,
        b.message,
        b.customer_budget,
        b.work_description,
        b.final_price,
        b.final_payment_status,
        b.final_paid_at,
        b.final_received_at,
        b.created_at,
        s.id AS service_id,
        s.service_name,
        s.price,
        s.min_price,
        s.max_price,
        c.name AS category_name,
        pp.profession,
        pp.whatsapp_number,
        pp.upi_id,
        pp.payment_qr,
        pp.qr_data,
        pp.advance_percentage,
        pp.profile_image,
        u.name AS provider_name,
        pay.amount AS paid_amount,
        pay.payment_status,
        pay.transaction_reference,
        pay.customer_screenshot,
        pay.customer_paid_at,
        pay.provider_received_at,
        (SELECT COUNT(*) FROM reviews WHERE booking_id = b.id) AS has_reviewed
    FROM bookings b
    INNER JOIN services s ON b.service_id = s.id
    LEFT JOIN categories c ON s.category_id = c.id
    INNER JOIN provider_profiles pp ON b.provider_id = pp.id
    INNER JOIN users u ON pp.user_id = u.id
    LEFT JOIN (
        SELECT p1.*
        FROM payments p1
        INNER JOIN (
            SELECT booking_id, MAX(id) AS max_id
            FROM payments
            GROUP BY booking_id
        ) p2 ON p1.id = p2.max_id
    ) pay ON b.id = pay.booking_id
    WHERE b.customer_id = ?
";

$params = [$customer_id];
$types = "i";

if ($search !== "") {
    $query .= " AND (s.service_name LIKE ? OR u.name LIKE ? OR c.name LIKE ? OR b.id LIKE ? OR b.status LIKE ?)";
    $like = "%" . $search . "%";
    $like_id = "%" . $clean_search . "%";
    $like_st = "%" . $status_search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like_id;
    $params[] = $like_st;
    $types .= "sssss";
}

if ($status_filter !== "" && in_array($status_filter, ["pending", "quote_sent", "accepted", "completed", "cancelled", "rejected"])) {
    $query .= " AND b.status = ?";
    $params[] = $status_filter;
    $types .= "s";
} elseif ($search === "") {
    // Cancelled bookings do not count in general bookings list; viewable via Cancelled filter or search
    $query .= " AND b.status != 'cancelled'";
}

$query .= " ORDER BY b.created_at DESC, b.id DESC";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$bookings_res = mysqli_stmt_get_result($stmt);

/* =========================================================
   COLLECT AUTOCOMPLETE SEARCH KEYWORDS
========================================================= */
$sugg_my_bookings = [];
try {
    $mb_sugg_res = mysqli_query($conn, "
        SELECT DISTINCT 
            b.id,
            b.created_at,
            b.status,
            s.service_name,
            u.name AS provider_name
        FROM bookings b
        INNER JOIN services s ON b.service_id = s.id
        INNER JOIN provider_profiles pp ON b.provider_id = pp.id
        INNER JOIN users u ON pp.user_id = u.id
        WHERE b.customer_id = {$customer_id}
        ORDER BY b.created_at DESC, b.id DESC
    ");
    if ($mb_sugg_res) {
        while ($row = mysqli_fetch_assoc($mb_sugg_res)) {
            if (!empty($row['id'])) {
                $sugg_my_bookings[] = ['label' => '#' . $row['id'], 'type' => 'Booking ID'];
            }
            if (!empty($row['service_name'])) {
                $sugg_my_bookings[] = ['label' => $row['service_name'], 'type' => 'Service'];
            }
            if (!empty($row['provider_name'])) {
                $sugg_my_bookings[] = ['label' => $row['provider_name'], 'type' => 'Provider'];
            }
        }
    }
} catch (Throwable $e) {
    // Graceful fallback for suggestions
}
$mb_statuses = ['Pending', 'Quote Sent', 'Accepted', 'Completed', 'Cancelled'];
foreach ($mb_statuses as $st) {
    $sugg_my_bookings[] = ['label' => $st, 'type' => 'Status'];
}

/* 2x2 METRICS (Matching Provider Bookings Grid Exactly) */
$r_all = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE customer_id = {$customer_id} AND status != 'cancelled'");
$stat_total = ($r_all && $row = mysqli_fetch_assoc($r_all)) ? (int)$row["total"] : 0;

$r_pend = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE customer_id = {$customer_id} AND status = 'pending'");
$stat_pending = ($r_pend && $row = mysqli_fetch_assoc($r_pend)) ? (int)$row["total"] : 0;

$r_acc = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE customer_id = {$customer_id} AND status = 'accepted'");
$stat_accepted = ($r_acc && $row = mysqli_fetch_assoc($r_acc)) ? (int)$row["total"] : 0;

$r_comp = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE customer_id = {$customer_id} AND status = 'completed'");
$stat_completed = ($r_comp && $row = mysqli_fetch_assoc($r_comp)) ? (int)$row["total"] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings & Reservations | CaptureHub</title>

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

        /* 2X2 METRICS GRID (2 UPPER, 2 LOWER - SAME AS PROVIDER BOOKINGS) */
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-top: 24px;
            margin-bottom: 35px;
        }

        .metric-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 8px;
            padding: 24px 26px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
        }

        .metric-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.04);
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

        .metric-icon-box {
            width: 56px;
            height: 56px;
            border-radius: 10px;
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #334155;
            flex-shrink: 0;
            border: 1px solid #e2e8f0;
            transition: all 0.2s ease;
        }

        .metric-card:hover .metric-icon-box {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }

        .metric-alert {
            background: #fffdf5;
            border-color: #fde68a;
        }

        .metric-alert .num {
            color: #b45309;
        }

        .metric-alert .metric-icon-box {
            background: #fef3c7;
            border-color: #fde68a;
            color: #b45309;
        }

        .metric-alert:hover .metric-icon-box {
            background: #b45309;
            color: #ffffff;
            border-color: #b45309;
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

        .stat-icon .material-symbols-outlined {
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

        /* TABLE CONTAINER */
        .table-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 60px;
        }

        .table-header {
            padding: 18px 24px;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
        }

        .table-header h3 {
            font-size: 16px;
            font-weight: 800;
            color: #111111;
        }

        .filters-wrap {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .filters-wrap select {
            padding: 8px 12px;
            border: 1px solid #dddddd;
            border-radius: 6px;
            font-size: 12px;
            outline: none;
            background: #ffffff;
        }

        .filter-btn {
            padding: 8px 14px;
            border: 1px solid #111111;
            background: #111111;
            color: #ffffff;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .simple-search-form {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 1;
            max-width: 480px;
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
            height: 42px;
            padding: 0 16px;
            font-size: 13.5px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            color: #111111;
            outline: none;
            box-sizing: border-box;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .simple-search-input:focus {
            border-color: #111111;
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.05);
        }

        .simple-search-btn {
            height: 42px;
            padding: 0 20px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: opacity 0.2s, transform 0.15s;
            white-space: nowrap;
        }

        .simple-search-btn:hover {
            opacity: 0.92;
            transform: translateY(-1px);
        }

        /* 3X3 SQUARE ORDERS GRID */
        .orders-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 22px;
            padding: 24px;
        }

        .order-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 22px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 16px;
            cursor: pointer;
            transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
            min-height: 260px;
        }

        .order-card:hover {
            transform: translateY(-4px);
            border-color: #111111;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08);
        }

        /* CARD ROW 1: ID, DATE, PROVIDER NAME, PROFESSION, SERVICE */
        .card-row-top {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .card-header-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 2px;
        }

        .card-id-badge {
            font-size: 11px;
            font-weight: 800;
            background: #f1f5f9;
            color: #475569;
            padding: 3px 8px;
            border-radius: 4px;
            letter-spacing: 0.5px;
        }

        .card-event-date {
            font-size: 11px;
            font-weight: 700;
            color: #1e293b;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 3px 8px;
            border-radius: 4px;
            white-space: nowrap;
        }

        .card-provider-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 2px;
        }

        .card-provider-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid #e2e8f0;
            flex-shrink: 0;
        }

        .card-provider-ph {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            flex-shrink: 0;
            font-weight: 700;
            color: #475569;
        }

        .card-provider-name {
            font-size: 15px;
            font-weight: 800;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.2;
        }

        .card-provider-prof {
            font-size: 11px;
            font-weight: 600;
            color: #2563eb;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .card-service-title {
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            background: #f8fafc;
            padding: 6px 10px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            margin-top: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* CARD ROW 2: STATUS & PAYMENT BADGES */
        .card-row-status {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            padding-top: 10px;
            border-top: 1px dashed #e2e8f0;
        }

        .status-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 8px;
            border-radius: 4px;
            text-transform: capitalize;
            line-height: 1.2;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .status-quote {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .status-accepted {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .status-completed {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .status-cancelled,
        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .pay-chip {
            font-size: 10px;
            font-weight: 700;
            padding: 3px 7px;
            border-radius: 4px;
            line-height: 1.2;
        }

        .pay-chip-confirmed {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        .pay-chip-pending {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        /* CARD ROW 3: FINAL PRICE & ACTION */
        .card-row-bottom {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
        }

        .card-price-wrap small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            margin-bottom: 2px;
        }

        .card-price-wrap .price-val {
            font-size: 17px;
            font-weight: 800;
            color: #0f172a;
            white-space: nowrap;
        }

        .card-actions-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .card-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.15s ease;
            white-space: nowrap;
            text-decoration: none;
            border: 1px solid transparent;
        }

        .card-btn-primary {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }
        .card-btn-primary:hover {
            background: #ffffff;
            color: #111111;
            border-color: #111111;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .card-btn-green {
            background: #059669;
            color: #ffffff;
            border-color: #059669;
        }
        .card-btn-green:hover {
            background: #047857;
        }

        .card-btn-outline {
            background: #ffffff;
            color: #111111;
            border: 1px solid #cbd5e1;
        }
        .card-btn-outline:hover {
            background: #f8fafc;
            border-color: #111111;
        }

        .card-btn-locked {
            background: #f1f5f9;
            color: #94a3b8;
            border: 1px solid #e2e8f0;
            cursor: not-allowed;
            font-size: 11px;
            padding: 6px 10px;
        }

        /* SQUARE FRAME POP-UP MODAL */
        .booking-modal-overlay {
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

        .booking-modal-overlay.active {
            display: flex;
            animation: modalFadeIn 0.2s ease-out;
        }

        .booking-modal-frame {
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
            max-height: calc(88vh - 135px);
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .modal-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }

        .modal-pill {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
        }

        .modal-pill small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            margin-bottom: 2px;
        }

        .modal-pill strong {
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
        }

        .modal-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 16px;
        }

        .modal-breakdown-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .modal-breakdown-table td {
            padding: 8px 0;
            border-bottom: 1px solid #f1f5f9;
        }

        .modal-breakdown-table tr:last-child td {
            border-bottom: none;
            padding-top: 10px;
            font-size: 14px;
            font-weight: 800;
        }

        .modal-frame-foot {
            padding: 16px 22px;
            border-top: 1px solid #e2e8f0;
            background: #fafafa;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            flex-shrink: 0;
        }

        /* FOOTER */
        footer {
            margin-top: auto;
            border-top: 1px solid #eeeeee;
            padding: 24px 0;
            text-align: center;
            font-size: 12px;
            color: #888888;
            background: #ffffff;
        }

        @media (max-width: 980px) {
            .orders-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 720px) {
            .container {
                padding: 0 16px !important;
            }
            .metrics-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }
            .orders-grid {
                grid-template-columns: 1fr;
                padding: 16px;
                gap: 16px;
            }
            .table-header {
                flex-direction: column;
                align-items: stretch;
                padding: 14px 16px;
                gap: 12px;
            }
            .simple-search-form {
                max-width: 100% !important;
            }
            .nav-links, .view-site-btn {
                display: none;
            }
            .mobile-toggle {
                display: flex;
            }
            .modal-grid-2 {
                grid-template-columns: 1fr;
            }
            .booking-modal-overlay {
                padding: 10px;
            }
            .booking-modal-frame {
                max-height: 92vh;
            }
            .modal-frame-head {
                padding: 14px 16px;
            }
            .modal-frame-body {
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
            .modal-frame-foot {
                flex-direction: column-reverse;
                align-items: stretch;
                padding: 12px 16px;
                gap: 8px;
            }
            .modal-frame-foot .card-btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'my_bookings'; require_once __DIR__ . '/../includes/header_customer.php'; ?>

<main class="container">
    <div class="page-header">
        <div class="header-top">
            <small>Client Portal</small>
            <h1>My Bookings & Reservations</h1>
        </div>

        <!-- 2X2 METRICS GRID (2 UPPER, 2 LOWER - SAME AS PROVIDER BOOKINGS) -->
        <div class="metrics-grid">
            <!-- 1. Total Bookings -->
            <a href="my_bookings.php" class="metric-card">
                <div>
                    <h4>Total Bookings</h4>
                    <span class="num"><?php echo $stat_total; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">event_note</span>
                </div>
            </a>

            <!-- 2. Pending Approval -->
            <a href="my_bookings.php?status=pending" class="metric-card <?php echo $stat_pending > 0 ? 'metric-alert' : ''; ?>">
                <div>
                    <h4>Pending Approval</h4>
                    <span class="num"><?php echo $stat_pending; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">schedule</span>
                </div>
            </a>

            <!-- 3. Confirmed Shoots -->
            <a href="my_bookings.php?status=accepted" class="metric-card">
                <div>
                    <h4>Confirmed Shoots</h4>
                    <span class="num"><?php echo $stat_accepted; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">event_available</span>
                </div>
            </a>

            <!-- 4. Completed -->
            <a href="my_bookings.php?status=completed" class="metric-card">
                <div>
                    <h4>Completed</h4>
                    <span class="num"><?php echo $stat_completed; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">check_circle</span>
                </div>
            </a>
        </div>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert-box <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <span class="material-symbols-outlined icon-sm"><?php echo $message_type === 'success' ? 'check_circle' : 'warning'; ?></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <!-- 3X3 BOOKINGS TABLE CARD -->
    <div class="table-card">
        <div class="table-header">
            <h3>Reservations & Orders (<?php echo mysqli_num_rows($bookings_res); ?>)</h3>

            <form method="GET" class="simple-search-form" style="display:flex; align-items:center; gap:8px; flex:1; max-width:440px;">
                <div class="search-input-wrap" style="flex:1;">
                    <input 
                        type="text" 
                        name="search" 
                        class="simple-search-input" 
                        placeholder="Search by provider, service, or #ID..." 
                        value="<?php echo htmlspecialchars($search); ?>"
                        autocomplete="off"
                    >
                </div>
                <button type="submit" class="simple-search-btn">
                    <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">search</span> Search
                </button>
                <?php if ($search !== "" || $status_filter !== ""): ?>
                    <a href="my_bookings.php" class="simple-reset-btn" style="font-size:13px; color:var(--text-sub); text-decoration:underline; white-space:nowrap; padding:4px 8px;">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (mysqli_num_rows($bookings_res) > 0): ?>
            <!-- 3X3 BOOKINGS GRID -->
            <div class="orders-grid">
                <?php while ($b = mysqli_fetch_assoc($bookings_res)): ?>
                    <?php
                    $st = strtolower($b["status"] ?? "pending");
                    $st_class = "status-pending";
                    $st_label = '<span class="material-symbols-outlined icon-status">schedule</span> Pending Approval';
                    if ($st === "quote_sent") {
                        $st_class = "status-quote";
                        $st_label = '<span class="material-symbols-outlined icon-status">chat</span> Quote Received';
                    } elseif ($st === "accepted") {
                        $st_class = "status-accepted";
                        $st_label = (($b["payment_status"] ?? "") === "provider_received" || ($b["payment_status"] ?? "") === "completed") ? '<span class="material-symbols-outlined icon-status">photo_camera</span> Confirmed Shoot' : '<span class="material-symbols-outlined icon-status">schedule</span> Advance Pending';
                    } elseif ($st === "completed") {
                        $st_class = "status-completed";
                        $st_label = '<span class="material-symbols-outlined icon-status">check_circle</span> Completed';
                    } elseif ($st === "cancelled" || $st === "rejected") {
                        $st_class = "status-cancelled";
                        $st_label = '<span class="material-symbols-outlined icon-status">cancel</span> Cancelled';
                    } else {
                        $st_label = ucfirst($st);
                    }

                    $bMin = !empty($b["min_price"]) ? (float)$b["min_price"] : (float)$b["price"];
                    $bMax = !empty($b["max_price"]) ? (float)$b["max_price"] : $bMin;
                    $priceRange = ($bMin != $bMax && $bMax > $bMin) ? "₹" . number_format($bMin, 0) . " - ₹" . number_format($bMax, 0) : "₹" . number_format($bMin, 0);
                    $finalP = !empty($b["final_price"]) ? (float)$b["final_price"] : 0;
                    $eventDate = !empty($b["booking_date"]) ? date("M d, Y", strtotime($b["booking_date"])) : "Date TBD";
                    $pay_status = $b["payment_status"] ?? "pending";
                    $final_pay_st = $b["final_payment_status"] ?? "pending";
                    $adv_40 = !empty($b['advance_amount']) ? (float)$b['advance_amount'] : ($finalP * 0.40);
                    $bal_60 = !empty($b['balance_amount']) ? (float)$b['balance_amount'] : ($finalP * 0.60);

                    $modalPayload = [
                        'id' => (int)$b['id'],
                        'service_name' => $b['service_name'],
                        'provider_name' => $b['provider_name'],
                        'profession' => !empty($b['profession']) ? $b['profession'] : 'Creative Specialist',
                        'event_date' => $eventDate,
                        'status' => $st,
                        'pay_status' => $pay_status,
                        'final_price' => $finalP,
                        'advance_40' => $adv_40,
                        'balance_60' => $bal_60,
                        'upi_id' => $b['upi_id'] ?? '',
                        'payment_qr' => $b['payment_qr'] ?? '',
                        'whatsapp' => $b['whatsapp_number'] ?? '',
                        'user_notes' => $b['user_notes'] ?? '',
                        'advance_received_at' => $b['advance_received_at'] ?? '',
                        'final_payment_status' => $final_pay_st,
                        'final_received_at' => $b['final_received_at'] ?? '',
                        'has_reviewed' => (int)($b['has_reviewed'] ?? 0)
                    ];
                    $jsonModal = htmlspecialchars(json_encode($modalPayload), ENT_QUOTES, 'UTF-8');
                    ?>

                    <div class="order-card" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                        <!-- ROW 1: ID, DATE, PROVIDER NAME, PROFESSION, SERVICE -->
                        <div class="card-row-top">
                            <div class="card-header-meta">
                                <span class="card-id-badge">#<?php echo (int)$b["id"]; ?></span>
                                <span class="card-event-date"><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">calendar_today</span><?php echo htmlspecialchars($eventDate); ?></span>
                            </div>

                            <div class="card-provider-row">
                                <?php if (!empty($b["profile_image"])): ?>
                                    <img src="../uploads/profiles/<?php echo htmlspecialchars($b["profile_image"]); ?>" alt="<?php echo htmlspecialchars($b["provider_name"]); ?>" class="card-provider-avatar">
                                <?php else: ?>
                                    <div class="card-provider-ph"><?php echo strtoupper(substr($b["provider_name"] ?? 'P', 0, 1)); ?></div>
                                <?php endif; ?>
                                <div style="overflow:hidden;">
                                    <div class="card-provider-name" title="<?php echo htmlspecialchars($b["provider_name"]); ?>">
                                        <?php echo htmlspecialchars($b["provider_name"]); ?>
                                    </div>
                                    <div class="card-provider-prof">
                                        <?php echo htmlspecialchars($b["profession"] ?? "Creative Specialist"); ?>
                                    </div>
                                </div>
                            </div>

                            <div class="card-service-title" title="<?php echo htmlspecialchars($b["service_name"]); ?>">
                                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">work</span><?php echo htmlspecialchars($b["service_name"]); ?>
                            </div>
                        </div>

                        <!-- ROW 2: STATUS & PAYMENT BADGES -->
                        <div class="card-row-status">
                            <span class="status-badge <?php echo $st_class; ?>">
                                <?php echo $st_label; ?>
                            </span>

                            <?php if ($st === "completed"): ?>
                                <?php if ($final_pay_st === "customer_paid"): ?>
                                    <span class="pay-chip pay-chip-pending" style="color:#047857; background:#dcfce7; border-color:#86efac;"><span class="material-symbols-outlined icon-xs">schedule</span> 60% Paid (Verifying)</span>
                                <?php elseif ($final_pay_st === "completed"): ?>
                                    <span class="pay-chip pay-chip-confirmed"><span class="material-symbols-outlined icon-xs">task_alt</span> 100% Fully Settled</span>
                                <?php else: ?>
                                    <span class="pay-chip pay-chip-pending" style="color:#991b1b; background:#fee2e2; border-color:#fecaca;"><span class="material-symbols-outlined icon-xs">payments</span> 60% Balance Due</span>
                                <?php endif; ?>
                            <?php elseif ($pay_status === "provider_received" || $pay_status === "completed"): ?>
                                <span class="pay-chip pay-chip-confirmed"><span class="material-symbols-outlined icon-xs">check_circle</span> 40% Confirmed</span>
                            <?php elseif ($pay_status === "customer_paid"): ?>
                                <span class="pay-chip pay-chip-pending"><span class="material-symbols-outlined icon-xs">payments</span> 40% Paid</span>
                            <?php elseif ($st === "accepted"): ?>
                                <span class="pay-chip pay-chip-pending" style="color:#d97706; background:#fffbeb; border-color:#fef3c7;"><span class="material-symbols-outlined icon-xs">schedule</span> Advance Due</span>
                            <?php endif; ?>
                        </div>

                        <!-- ROW 3: FINAL PRICE & ACTIONS -->
                        <div class="card-row-bottom">
                            <div class="card-price-wrap">
                                <small><?php echo ($finalP > 0) ? 'Agreed Price' : 'Package Price'; ?></small>
                                <div class="price-val">
                                    <?php echo ($finalP > 0) ? '₹' . number_format($finalP, 0) : htmlspecialchars($priceRange); ?>
                                </div>
                            </div>

                            <div class="card-actions-wrap" onclick="event.stopPropagation()">
                                <?php if ($st === "quote_sent"): ?>
                                    <a href="my_bookings.php?accept_quote=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-green" onclick="return confirm('Accept this price quote of ₹<?php echo number_format($finalP, 0); ?>?');">
                                        Accept Quote
                                    </a>
                                <?php elseif ($st === "accepted" && ($pay_status !== "customer_paid" && $pay_status !== "provider_received" && $pay_status !== "completed")): ?>
                                    <button type="button" class="card-btn card-btn-primary" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                                        Pay Advance →
                                    </button>
                                <?php elseif ($st === "completed" && $final_pay_st === "pending"): ?>
                                    <!-- 60% PAYMENT DONE BUTTON (AS REQUESTED) -->
                                    <a href="my_bookings.php?action=pay_60&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-green" onclick="return confirm('Confirm that 60% remaining balance (₹<?php echo number_format($bal_60, 0); ?>) has been paid to the provider?');">
                                        <span class="material-symbols-outlined icon-sm" style="margin-right:3px;">payments</span> 60% Payment Done
                                    </a>
                                <?php elseif ($st === "completed" && $final_pay_st === "customer_paid"): ?>
                                    <button type="button" class="card-btn card-btn-outline" onclick="openBookingModal(<?php echo $jsonModal; ?>)" style="color:#047857; border-color:#86efac;">
                                        <span class="material-symbols-outlined icon-xs" style="margin-right:3px;">schedule</span> 60% Sent
                                    </button>
                                <?php elseif ($st === "completed" && $final_pay_st === "completed" && !(int)($b['has_reviewed'] ?? 0)): ?>
                                    <a href="review.php?booking_id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-primary">
                                        <span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:3px;">star</span> Rate & Review
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="card-btn card-btn-outline" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                                        Details <span class="material-symbols-outlined icon-xs" style="margin-left:2px;">arrow_outward</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 60px 20px; color: #64748b;">
                <div style="font-size: 36px; margin-bottom: 10px;"><span class="material-symbols-outlined" style="font-size:48px; color:#cbd5e1;">assignment</span></div>
                <h4 style="font-size: 16px; font-weight: 700; color: #1e293b; margin-bottom: 4px;">No Bookings Found</h4>
                <p style="font-size: 13px;">You have no reservations matching the selected filter. Explore creative services to book a shoot!</p>
                <div style="margin-top: 18px;">
                    <a href="browse_services.php" class="card-btn card-btn-primary" style="display:inline-flex;">Browse Services →</a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    </main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<!-- SQUARE FRAME POP-UP MODAL (LIKE PROVIDER PANEL) -->
    <div class="booking-modal-overlay" id="bookingModalOverlay" data-lenis-prevent onclick="closeBookingModal(event)">
        <div class="booking-modal-frame" data-lenis-prevent onclick="event.stopPropagation()">
            <div class="modal-frame-head">
                <button type="button" class="modal-close-btn" onclick="closeBookingModal()" aria-label="Close modal"><span class="material-symbols-outlined icon-sm">close</span></button>
                <div style="display:flex; align-items:center; gap:10px;">
                    <h3 style="margin:0; font-size:17px; font-weight:800; color:#0f172a;">
                        Reservation <span id="mBookingId" style="color:#2563eb;">#000</span>
                    </h3>
                    <span id="mStatusBadge" class="status-badge">Pending</span>
                </div>
            </div>

            <div class="modal-frame-body" id="mFrameBody" data-lenis-prevent>
                <!-- Provider & Service 2-col Grid -->
                <div class="modal-grid-2">
                    <div class="modal-pill">
                        <small>Service Package</small>
                        <strong id="mServiceName">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Scheduled Shoot Date</small>
                        <strong id="mEventDate">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Creative Provider</small>
                        <strong id="mProviderName">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Provider Discipline</small>
                        <strong id="mProviderProf">—</strong>
                    </div>
                </div>

                <!-- Provider Direct Contact -->
                <div class="modal-box" id="mContactBox">
                    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                        <div>
                            <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#64748b;">
                                Provider Direct Contact
                            </div>
                            <div style="font-size:13px; font-weight:700; color:#0f172a; margin-top:2px;">
                                Chat directly for shoot logistics & custom timing
                            </div>
                        </div>
                        <a href="#" id="mWaLink" target="_blank" rel="noopener noreferrer" class="card-btn card-btn-green" style="display:none;">
                            <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">chat</span> WhatsApp Chat
                        </a>
                    </div>
                </div>

                <!-- Work Description / Client Requirements -->
                <div class="modal-box" id="mWorkBox">
                    <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#64748b; margin-bottom:6px;">
                        Special Requirements & Event Notes
                    </div>
                    <div id="mBudgetWrap" style="display:none; font-size:12px; font-weight:700; color:#065f46; margin-bottom:8px; background:#ecfdf5; padding:6px 10px; border-radius:6px; border:1px solid #a7f3d0;">
                        Target Client Budget: ₹<span id="mBudget">0</span>
                    </div>
                    <p id="mWorkDesc" style="font-size:13px; color:#334155; line-height:1.6; margin:0; white-space:pre-wrap;"></p>
                </div>

                <!-- Financial Breakdown -->
                <div class="modal-box">
                    <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#64748b; margin-bottom:10px;">
                        Pricing & Milestone Settlements
                    </div>
                    <table class="modal-breakdown-table">
                        <tr>
                            <td style="color:#475569;">Agreed Total Price:</td>
                            <td style="text-align:right; font-weight:700; color:#0f172a;" id="mFinalPrice">₹0</td>
                        </tr>
                        <tr>
                            <td style="color:#475569;">40% Advance Deposit (Booking Lock):</td>
                            <td style="text-align:right; font-weight:700;" id="mAdvPrice">₹0</td>
                        </tr>
                        <tr>
                            <td style="color:#475569;">Remaining 60% Balance (Upon Shoot Completion):</td>
                            <td style="text-align:right; font-weight:700;" id="mBalPrice">₹0</td>
                        </tr>
                    </table>

                    <div id="mPayStatusBox" style="margin-top:10px; font-size:12px;"></div>
                </div>

                <!-- Payment Credentials (QR / UPI) -->
                <div class="modal-box" id="mPaymentDetailsBox" style="display:none; background:#f8fafc; border:1.5px dashed #cbd5e1;">
                    <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#475569; margin-bottom:8px;">
                        Direct Provider Payment Details
                    </div>
                    <div id="mUpiWrap" style="font-size:13px; color:#0f172a; margin-bottom:6px; font-weight:600;">
                        UPI ID: <span id="mUpiVal" style="font-family:monospace; background:#e2e8f0; padding:2px 6px; border-radius:4px;"></span>
                    </div>
                    <div id="mQrWrap" style="margin-top:8px;">
                        <span style="font-size:11.5px; color:#64748b; display:block; margin-bottom:4px;">Provider Payment QR Code:</span>
                        <img id="mQrImg" src="" alt="Payment QR Code" style="width:180px; height:180px; aspect-ratio:1/1; object-fit:contain; border-radius:8px; border:1px solid #e2e8f0; display:block;">
                    </div>
                </div>
            </div>

            <div class="modal-frame-foot" id="mFooterActions">
                <!-- Injected via JavaScript -->
            </div>
        </div>
    </div>

    <!-- LENIS & MODAL SCRIPT -->
    <script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
    <script>
    let lenis = null;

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

        // Prevent wheel / touchmove on modal overlay from scrolling the background webpage
        const modalOverlay = document.getElementById('bookingModalOverlay');
        const modalFrame = document.querySelector('.booking-modal-frame');
        const modalBody = document.getElementById('mFrameBody');

        if (modalOverlay) {
            modalOverlay.addEventListener('wheel', function(e) {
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
    });

    function openBookingModal(data) {
        document.getElementById('mBookingId').innerText = '#' + data.id;

        // Status badge
        const badge = document.getElementById('mStatusBadge');
        badge.className = 'status-badge';
        if (data.status === 'quote_sent') {
            badge.classList.add('status-quote');
            badge.innerHTML = '<span class="material-symbols-outlined icon-status">chat</span> Quote Received';
        } else if (data.status === 'accepted') {
            badge.classList.add('status-accepted');
            badge.innerHTML = (data.pay_status === 'provider_received' || data.pay_status === 'completed') ? '<span class="material-symbols-outlined icon-status">photo_camera</span> Confirmed Shoot' : '<span class="material-symbols-outlined icon-status">schedule</span> Advance Pending';
        } else if (data.status === 'completed') {
            badge.classList.add('status-completed');
            badge.innerHTML = '<span class="material-symbols-outlined icon-status">check_circle</span> Completed';
        } else if (data.status === 'cancelled' || data.status === 'rejected') {
            badge.classList.add('status-cancelled');
            badge.innerHTML = '<span class="material-symbols-outlined icon-status">cancel</span> Cancelled';
        } else {
            badge.classList.add('status-pending');
            badge.innerHTML = '<span class="material-symbols-outlined icon-status">schedule</span> Pending Approval';
        }

        // Details
        document.getElementById('mServiceName').innerText = data.service_name;
        document.getElementById('mEventDate').innerText = data.event_date;
        document.getElementById('mProviderName').innerText = data.provider_name;
        document.getElementById('mProviderProf').innerText = data.profession;

        // WhatsApp
        const waLink = document.getElementById('mWaLink');
        if (data.whatsapp) {
            const cleanWa = data.whatsapp.replace(/[^0-9]/g, '');
            waLink.href = 'https://wa.me/' + cleanWa + '?text=' + encodeURIComponent('Hi ' + data.provider_name + ', regarding Booking #' + data.id + ' on CaptureHub: ' + data.service_name);
            waLink.style.display = 'inline-flex';
        } else {
            waLink.style.display = 'none';
        }

        // Work description
        const budgetWrap = document.getElementById('mBudgetWrap');
        if (data.budget_price && Number(data.budget_price) > 0) {
            budgetWrap.style.display = 'block';
            document.getElementById('mBudget').innerText = Number(data.budget_price).toLocaleString();
        } else {
            budgetWrap.style.display = 'none';
        }

        const workDesc = document.getElementById('mWorkDesc');
        if (data.work_description && data.work_description.trim() !== '') {
            workDesc.innerText = data.work_description;
        } else if (data.user_notes && data.user_notes.trim() !== '') {
            workDesc.innerText = data.user_notes;
        } else {
            workDesc.innerText = 'No special client note provided.';
        }

        // Financial Breakdown
        document.getElementById('mFinalPrice').innerText = '₹' + Number(data.final_price || 0).toLocaleString();
        document.getElementById('mAdvPrice').innerText = '₹' + Number(data.advance_40 || 0).toLocaleString();
        document.getElementById('mBalPrice').innerText = '₹' + Number(data.balance_60 || 0).toLocaleString();

        // Payment status note
        const payStatusBox = document.getElementById('mPayStatusBox');
        let payNoteHtml = '';

        if (data.status === 'completed') {
            if (data.final_payment_status === 'completed') {
                payNoteHtml = '<span style="color:#047857; font-weight:800; display:inline-flex; align-items:center; gap:3px;"><span class="material-symbols-outlined icon-xs">task_alt</span> 100% Fully Settled & Completed. All payments confirmed received.</span>';
            } else if (data.final_payment_status === 'customer_paid') {
                payNoteHtml = '<span style="color:#047857; font-weight:700; display:inline-flex; align-items:center; gap:3px;"><span class="material-symbols-outlined icon-xs">schedule</span> 60% Balance Paid by You: Awaiting provider confirmation.</span>';
            } else {
                payNoteHtml = '<span style="color:#991b1b; font-weight:800; display:inline-flex; align-items:center; gap:3px;"><span class="material-symbols-outlined icon-xs">payments</span> Shoot Completed: Remaining 60% balance of ₹' + Number(data.balance_60 || 0).toLocaleString() + ' is due.</span>';
            }
        } else if (data.pay_status === 'provider_received' || data.pay_status === 'completed') {
            payNoteHtml = '<span style="color:#047857; font-weight:700; display:inline-flex; align-items:center; gap:3px;"><span class="material-symbols-outlined icon-xs">check_circle</span> 40% Advance Deposit Confirmed by Provider. Shoot reservation secured.</span>';
        } else if (data.pay_status === 'customer_paid') {
            payNoteHtml = '<span style="color:#1d4ed8; font-weight:700; display:inline-flex; align-items:center; gap:3px;"><span class="material-symbols-outlined icon-xs">payments</span> 40% Advance Paid: Waiting for provider confirmation.</span>';
        } else if (data.status === 'accepted') {
            payNoteHtml = '<span style="color:#d97706; font-weight:700; display:inline-flex; align-items:center; gap:3px;"><span class="material-symbols-outlined icon-xs">schedule</span> 40% Advance Deposit (₹' + Number(data.advance_40 || 0).toLocaleString() + ') is due to confirm this shoot.</span>';
        } else {
            payNoteHtml = '<span style="color:#64748b;">Pricing quote pending provider review.</span>';
        }
        payStatusBox.innerHTML = payNoteHtml;

        // Payment Credentials Box (UPI / QR)
        const payDetailsBox = document.getElementById('mPaymentDetailsBox');
        if (data.upi_id || data.payment_qr) {
            payDetailsBox.style.display = 'block';
            if (data.upi_id) {
                document.getElementById('mUpiWrap').style.display = 'block';
                document.getElementById('mUpiVal').innerText = data.upi_id;
            } else {
                document.getElementById('mUpiWrap').style.display = 'none';
            }

            const qrImg = document.getElementById('mQrImg');
            if (data.payment_qr) {
                qrImg.src = '../uploads/qr/' + data.payment_qr;
                document.getElementById('mQrWrap').style.display = 'block';
            } else {
                document.getElementById('mQrWrap').style.display = 'none';
            }
        } else {
            payDetailsBox.style.display = 'none';
        }

        // Action Buttons in Modal
        const footerActions = document.getElementById('mFooterActions');
        let actionsHtml = '';

        if (data.status === 'quote_sent') {
            actionsHtml = `
                <a href="my_bookings.php?accept_quote=${data.id}" class="card-btn card-btn-green" onclick="return confirm('Accept this quote?');">Accept Quote (₹${Number(data.final_price || 0).toLocaleString()})</a>
                <a href="my_bookings.php?decline_quote=${data.id}" class="card-btn card-btn-outline" style="color:#dc2626; border-color:#fca5a5;" onclick="return confirm('Decline this quote?');">Decline Quote</a>
            `;
        } else if (data.status === 'accepted' && (data.pay_status !== 'customer_paid' && data.pay_status !== 'provider_received' && data.pay_status !== 'completed')) {
            actionsHtml = `
                <form method="POST" action="my_bookings.php" style="grid-column:1/-1; width:100%; display:contents;">
                    <input type="hidden" name="booking_id" value="${data.id}">
                    <button type="submit" name="mark_paid" class="card-btn card-btn-primary" style="grid-column:1/-1; width:100%; min-height:44px;" onclick="return confirm('Confirm that you have transferred the 40% advance deposit to the provider?');">
                        <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">payments</span> I Paid 40% Advance (₹${Number(data.advance_40 || 0).toLocaleString()})
                    </button>
                </form>
            `;
        } else if (data.status === 'completed') {
            if (data.final_payment_status === 'pending') {
                actionsHtml = `
                    <a href="my_bookings.php?action=pay_60&id=${data.id}" class="card-btn card-btn-green" style="grid-column:1/-1; width:100%; min-height:44px;" onclick="return confirm('Confirm that you have transferred the 60% balance payment of ₹' + Number(data.balance_60 || 0).toLocaleString() + ' to the provider?');">
                        <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">payments</span> 60% Payment Done (₹${Number(data.balance_60 || 0).toLocaleString()})
                    </a>
                `;
            } else if (data.final_payment_status === 'customer_paid') {
                actionsHtml = `
                    <div style="grid-column:1/-1; width:100%; text-align:center; font-size:13px; color:#047857; font-weight:700; display:inline-flex; align-items:center; justify-content:center; gap:4px; min-height:44px;">
                        <span class="material-symbols-outlined icon-xs">schedule</span> You marked 60% balance as paid. Provider will confirm receipt.
                    </div>
                `;
            } else {
                actionsHtml = `
                    <div style="grid-column:1/-1; width:100%; display:contents;">
                        ${!data.has_reviewed ? `<a href="review.php?booking_id=${data.id}" class="card-btn card-btn-primary" style="grid-column:1/-1; width:100%; min-height:44px;"><span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:4px;">star</span> Leave Review</a>` : `<span class="card-btn card-btn-locked" style="grid-column:1/-1; width:100%; min-height:44px;"><span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:4px;">grade</span> Reviewed</span>`}
                    </div>
                `;
            }
        } else if (data.status === 'pending') {
            actionsHtml = `
                <a href="my_bookings.php?cancel=${data.id}" class="card-btn card-btn-outline" style="grid-column:1/-1; width:100%; min-height:44px; color:#dc2626; border-color:#fca5a5;" onclick="return confirm('Cancel this booking request?');">Cancel Booking Request</a>
            `;
        } else {
            actionsHtml = ``;
        }

        footerActions.innerHTML = actionsHtml;

        const modal = document.getElementById('bookingModalOverlay');
        modal.classList.add('active');

        // Stop Lenis & lock background scroll
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';

        // Reset scroll position
        const modalBody = document.getElementById('mFrameBody');
        if (modalBody) modalBody.scrollTop = 0;
    }

    function closeBookingModal(e) {
        if (e && e.target && e.target.id !== 'bookingModalOverlay' && !e.target.classList.contains('modal-close-btn')) {
            return;
        }
        const modal = document.getElementById('bookingModalOverlay');
        if (modal) {
            modal.classList.remove('active');
        }

        // Resume Lenis & unlock background scroll
        if (lenis) lenis.start();
        document.body.style.overflow = '';
        document.documentElement.style.overflow = '';
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('bookingModalOverlay');
            if (modal && modal.classList.contains('active')) {
                closeBookingModal();
            }
        }
    });
</script>

<script src="../assets/search_autocomplete.js?v=2.2.3"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initSearchAutocomplete({
            input: '.simple-search-input',
            suggestions: <?php echo json_encode($sugg_my_bookings, JSON_UNESCAPED_UNICODE); ?>,
            liveFilterSelector: '.order-card'
        });
    });
</script>

</body>
</html>