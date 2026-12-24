<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/mail.php";

/* Ensure min_price & max_price columns exist */
$col_check = mysqli_query($conn, "SHOW COLUMNS FROM services LIKE 'min_price'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    @mysqli_query($conn, "ALTER TABLE services ADD COLUMN min_price DECIMAL(10,2) DEFAULT NULL AFTER price, ADD COLUMN max_price DECIMAL(10,2) DEFAULT NULL AFTER min_price");
    @mysqli_query($conn, "UPDATE services SET min_price = price, max_price = price WHERE min_price IS NULL");
}

/* Ensure final_payment_status exists on bookings */
$chk_final_pay = mysqli_query($conn, "SHOW COLUMNS FROM bookings LIKE 'final_payment_status'");
if ($chk_final_pay && mysqli_num_rows($chk_final_pay) === 0) {
    @mysqli_query($conn, "ALTER TABLE bookings ADD COLUMN final_payment_status ENUM('pending', 'customer_paid', 'completed') NOT NULL DEFAULT 'pending' AFTER final_price, ADD COLUMN final_paid_at DATETIME DEFAULT NULL AFTER final_payment_status, ADD COLUMN final_received_at DATETIME DEFAULT NULL AFTER final_paid_at");
}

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

/* =========================================================
   GET PROVIDER ID
========================================================= */
$p_stmt = mysqli_prepare($conn, "SELECT id FROM provider_profiles WHERE user_id = ?");
mysqli_stmt_bind_param($p_stmt, "i", $user_id);
mysqli_stmt_execute($p_stmt);
$p_row = mysqli_fetch_assoc(mysqli_stmt_get_result($p_stmt));
mysqli_stmt_close($p_stmt);

$provider_id = $p_row ? (int)$p_row["id"] : 0;

/* =========================================================
   UPDATE BOOKING STATUS & QUOTES
========================================================= */
if (isset($_GET["action"]) && isset($_GET["id"])) {
    $booking_id = intval($_GET["id"]);
    $action = $_GET["action"];
    $valid_actions = [
        "accept" => "accepted",
        "complete" => "completed",
        "decline" => "rejected"
    ];

    if ($action === "send_quote") {
        $final_price = isset($_POST["final_price"]) ? floatval($_POST["final_price"]) : (isset($_GET["final_price"]) ? floatval($_GET["final_price"]) : 0);
        if ($final_price <= 0) {
            $message = "Please enter a valid final price quote.";
            $message_type = "error";
        } else {
            $q_stmt = mysqli_prepare($conn, "
                UPDATE bookings 
                SET final_price = ?, status = 'quote_sent' 
                WHERE id = ? AND provider_id = ? AND status IN ('pending', 'quote_sent')
            ");
            mysqli_stmt_bind_param($q_stmt, "dii", $final_price, $booking_id, $provider_id);
            if (mysqli_stmt_execute($q_stmt) && mysqli_stmt_affected_rows($q_stmt) >= 0) {
                $message = "Final price quote of ₹" . number_format($final_price, 0) . " sent for Booking #{$booking_id}. Awaiting client's 'Final Booking' confirmation.";
                $message_type = "success";
            } else {
                $message = "Failed to send final price quote.";
                $message_type = "error";
            }
            mysqli_stmt_close($q_stmt);
        }
    } elseif (array_key_exists($action, $valid_actions)) {
        $new_st = $valid_actions[$action];

        if ($action === "complete") {
            // Verify shoot date: Work completion unlocks only on or after the scheduled date
            $chk_date = mysqli_prepare($conn, "SELECT booking_date FROM bookings WHERE id = ? AND provider_id = ?");
            mysqli_stmt_bind_param($chk_date, "ii", $booking_id, $provider_id);
            mysqli_stmt_execute($chk_date);
            $b_date_row = mysqli_fetch_assoc(mysqli_stmt_get_result($chk_date));
            mysqli_stmt_close($chk_date);

            $today_str = date('Y-m-d');
            if ($b_date_row && !empty($b_date_row["booking_date"]) && $b_date_row["booking_date"] > $today_str) {
                $shoot_formatted = date("M d, Y", strtotime($b_date_row["booking_date"]));
                $message = "Cannot mark Booking #{$booking_id} as completed before the scheduled shoot date ({$shoot_formatted}). Work completion unlocks on or after the shoot date.";
                $message_type = "error";
            } else {
                $upd_stmt = mysqli_prepare($conn, "UPDATE bookings SET status = ? WHERE id = ? AND provider_id = ?");
                mysqli_stmt_bind_param($upd_stmt, "sii", $new_st, $booking_id, $provider_id);
                if (mysqli_stmt_execute($upd_stmt)) {
                    // Fetch booking, customer, service, and provider information for email notification
                    $dt_stmt = mysqli_prepare($conn, "
                        SELECT 
                            b.id AS booking_id,
                            b.booking_date,
                            b.final_price,
                            s.service_name,
                            s.price AS base_price,
                            cu.name AS customer_name,
                            cu.email AS customer_email,
                            pu.name AS provider_name,
                            pp.whatsapp_number,
                            pp.upi_id
                        FROM bookings b
                        INNER JOIN services s ON b.service_id = s.id
                        INNER JOIN users cu ON b.customer_id = cu.id
                        INNER JOIN provider_profiles pp ON b.provider_id = pp.id
                        INNER JOIN users pu ON pp.user_id = pu.id
                        WHERE b.id = ? AND b.provider_id = ?
                        LIMIT 1
                    ");
                    mysqli_stmt_bind_param($dt_stmt, "ii", $booking_id, $provider_id);
                    mysqli_stmt_execute($dt_stmt);
                    $info = mysqli_fetch_assoc(mysqli_stmt_get_result($dt_stmt));
                    mysqli_stmt_close($dt_stmt);

                    if ($info && !empty($info["customer_email"])) {
                        $c_name = $info["customer_name"];
                        $c_email = $info["customer_email"];
                        $p_name = $info["provider_name"];
                        $p_upi = $info["upi_id"];
                        $p_wa = $info["whatsapp_number"];
                        $s_name = $info["service_name"];
                        $b_date = date("F j, Y", strtotime($info["booking_date"]));
                        
                        $total_price = ($info["final_price"] > 0) ? (float)$info["final_price"] : (float)$info["base_price"];
                        $advance_paid = round($total_price * 0.40, 2);
                        $rem_balance = round($total_price * 0.60, 2);

                        $mail_subj = "[CaptureHub] Work Completed: Booking #{$booking_id} — Remaining 60% Balance Due Within 36 Hours";
                        $mail_heading = "Shoot Completed & Balance Reminder";

                        $mail_html = '
                        <p class="paragraph">Dear <strong>' . htmlspecialchars($c_name) . '</strong>,</p>
                        <p class="paragraph">
                            Great news! Your service provider <strong>' . htmlspecialchars($p_name) . '</strong> has confirmed that the photography / videography work for your booking <strong>#' . $booking_id . ' (' . htmlspecialchars($s_name) . ')</strong> is now <strong>Completed</strong>.
                        </p>

                        <!-- BOOKING & PAYMENT SUMMARY CARD -->
                        <table width="100%" cellpadding="0" cellspacing="0" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin: 20px 0; overflow: hidden;">
                            <tr>
                                <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; font-size: 12px; color: #64748b; font-weight: 700; text-transform: uppercase;">
                                    Booking Summary
                                </td>
                                <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; text-align: right; font-size: 12px; color: #166534; font-weight: 800;">
                                    Status: Completed
                                </td>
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
                                <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">₹' . number_format($total_price, 2) . '</td>
                            </tr>
                            <tr>
                                <td style="padding: 10px 18px; font-size: 13px; color: #475569;">40% Advance Payment:</td>
                                <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #166534;">₹' . number_format($advance_paid, 2) . ' (Paid)</td>
                            </tr>
                            <tr style="background: #fef2f2;">
                                <td style="padding: 14px 18px; font-size: 14px; font-weight: 800; color: #991b1b; border-top: 1px solid #fecaca;">
                                    Remaining 60% Balance Due:
                                </td>
                                <td style="padding: 14px 18px; text-align: right; font-size: 17px; font-weight: 800; color: #991b1b; border-top: 1px solid #fecaca;">
                                    ₹' . number_format($rem_balance, 2) . '
                                </td>
                            </tr>
                        </table>

                        <!-- 36-HOUR PAYMENT DEADLINE ALERT -->
                        <div style="background: #fff1f2; border: 2px solid #e11d48; border-radius: 8px; padding: 18px 20px; margin: 24px 0;">
                            <div style="font-size: 15px; font-weight: 800; color: #9f1239; margin-bottom: 6px;">
                                URGENT NOTICE: 60% BALANCE MUST BE PAID WITHIN 36 HOURS
                            </div>
                            <p style="font-size: 13px; color: #881337; margin: 0 0 12px 0; line-height: 1.5;">
                                As the shoot is officially completed, you are required to settle the remaining <strong>60% balance of ₹' . number_format($rem_balance, 2) . '</strong> directly with provider <strong>' . htmlspecialchars($p_name) . '</strong> within <strong>36 hours</strong>.
                            </p>
                            <div style="background: #ffffff; border: 1px solid #fecdd3; border-radius: 6px; padding: 12px 16px; font-size: 13px; color: #334155;">
                                ' . (!empty($p_upi) ? '<div style="margin-bottom: 6px;"><strong>Provider UPI ID:</strong> <span style="font-family: monospace; background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-weight: 700; color: #0f172a;">' . htmlspecialchars($p_upi) . '</span></div>' : '') . '
                                ' . (!empty($p_wa) ? '<div><strong>Provider WhatsApp / Contact:</strong> <a href="https://wa.me/' . preg_replace('/[^0-9]/', '', $p_wa) . '" style="color: #059669; font-weight: 700; text-decoration: none;">' . htmlspecialchars($p_wa) . '</a></div>' : '') . '
                            </div>
                        </div>

                        <p class="paragraph" style="font-size: 13px; color: #64748b;">
                            After completing the transfer, please verify with your provider and share your rating and review on CaptureHub.
                        </p>';

                        $bookings_link = get_app_base_url() . "/customer/my_bookings.php";
                        $email_body = get_app_email_template("Work Completed | CaptureHub", $mail_heading, $mail_html, "View Booking & Details", $bookings_link);

                        send_app_mail($c_email, $c_name, $mail_subj, $email_body);

                        $message = "Booking #{$booking_id} marked as Completed. Great job on the shoot! An email notification regarding the work completion and 60% balance payment (due within 36 hours) has been sent to client " . htmlspecialchars($c_name) . " (" . htmlspecialchars($c_email) . ").";
                    } else {
                        $message = "Booking #{$booking_id} marked as Completed. Great job on the shoot!";
                    }
                    $message_type = "success";
                } else {
                    $message = "Failed to update booking status.";
                    $message_type = "error";
                }
                mysqli_stmt_close($upd_stmt);
            }
        } else {
            $upd_stmt = mysqli_prepare($conn, "UPDATE bookings SET status = ? WHERE id = ? AND provider_id = ?");
            mysqli_stmt_bind_param($upd_stmt, "sii", $new_st, $booking_id, $provider_id);
            if (mysqli_stmt_execute($upd_stmt)) {
                $message = "Booking #{$booking_id} marked as " . ucfirst($new_st) . ".";
                $message_type = "success";
            } else {
                $message = "Failed to update booking status.";
                $message_type = "error";
            }
            mysqli_stmt_close($upd_stmt);
        }
    } elseif ($action === "receive_payment") {
        $pay_upd = mysqli_prepare($conn, "
            UPDATE payments 
            SET payment_status = 'provider_received', provider_received_at = NOW() 
            WHERE booking_id = ? AND provider_id = ?
        ");
        mysqli_stmt_bind_param($pay_upd, "ii", $booking_id, $provider_id);
        if (mysqli_stmt_execute($pay_upd) && mysqli_stmt_affected_rows($pay_upd) > 0) {
            // Confirm booking status to accepted
            $b_conf = mysqli_prepare($conn, "UPDATE bookings SET status = 'accepted' WHERE id = ? AND provider_id = ?");
            mysqli_stmt_bind_param($b_conf, "ii", $booking_id, $provider_id);
            mysqli_stmt_execute($b_conf);
            mysqli_stmt_close($b_conf);

            $message = "Payment for Booking #{$booking_id} has been marked as Received & Confirmed! This booking is now officially Final Booked.";
            $message_type = "success";

            // Fetch customer & booking details to send 40% Advance Confirmed email to customer
            $dt_stmt = mysqli_prepare($conn, "
                SELECT b.id, b.final_price, b.booking_date, s.service_name, s.price AS base_price,
                       cu.name AS customer_name, cu.email AS customer_email,
                       pu.name AS provider_name, pp.profession, pp.whatsapp_number
                FROM bookings b
                INNER JOIN services s ON b.service_id = s.id
                INNER JOIN users cu ON b.customer_id = cu.id
                INNER JOIN provider_profiles pp ON b.provider_id = pp.id
                INNER JOIN users pu ON pp.user_id = pu.id
                WHERE b.id = ? AND b.provider_id = ?
                LIMIT 1
            ");
            if ($dt_stmt) {
                mysqli_stmt_bind_param($dt_stmt, "ii", $booking_id, $provider_id);
                mysqli_stmt_execute($dt_stmt);
                $info = mysqli_fetch_assoc(mysqli_stmt_get_result($dt_stmt));
                mysqli_stmt_close($dt_stmt);

                if ($info && !empty($info["customer_email"])) {
                    $c_name = $info["customer_name"];
                    $c_email = $info["customer_email"];
                    $p_name = $info["provider_name"];
                    $p_wa = $info["whatsapp_number"];
                    $s_name = $info["service_name"];
                    $b_date = !empty($info["booking_date"]) ? date("F j, Y", strtotime($info["booking_date"])) : "Scheduled Date";
                    $total_price = ($info["final_price"] > 0) ? (float)$info["final_price"] : (float)$info["base_price"];
                    $advance_paid = round($total_price * 0.40, 2);
                    $rem_balance = round($total_price * 0.60, 2);

                    $mail_subj = "[CaptureHub] Advance Confirmed! Your Booking #{$booking_id} is Officially Booked";
                    $mail_heading = "Booking Officially Confirmed!";
                    $mail_html = '
                    <p class="paragraph">Dear <strong>' . htmlspecialchars($c_name) . '</strong>,</p>
                    <p class="paragraph">
                        Great news! Your creative provider <strong>' . htmlspecialchars($p_name) . '</strong> has confirmed receipt of your <strong>40% advance payment (₹' . number_format($advance_paid, 2) . ')</strong> for Booking <strong>#' . $booking_id . ' (' . htmlspecialchars($s_name) . ')</strong>.
                    </p>
                    <p class="paragraph">
                        Your booking is now officially <strong>Confirmed & Booked</strong> in the provider\'s calendar.
                    </p>

                    <!-- BOOKING SUMMARY CARD -->
                    <table width="100%" cellpadding="0" cellspacing="0" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin: 20px 0; overflow: hidden;">
                        <tr>
                            <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; font-size: 12px; color: #64748b; font-weight: 700; text-transform: uppercase;">
                                Booking Summary
                            </td>
                            <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; text-align: right; font-size: 12px; color: #166534; font-weight: 800;">
                                Status: Confirmed & Booked
                            </td>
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
                            <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Provider:</td>
                            <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">' . htmlspecialchars($p_name) . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Agreed Total Price:</td>
                            <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">₹' . number_format($total_price, 2) . '</td>
                        </tr>
                        <tr style="background: #f0fdf4;">
                            <td style="padding: 12px 18px; font-size: 13px; font-weight: 700; color: #166534; border-top: 1px solid #bbf7d0;">
                                40% Advance Deposit:
                            </td>
                            <td style="padding: 12px 18px; text-align: right; font-size: 14px; font-weight: 800; color: #166534; border-top: 1px solid #bbf7d0;">
                                ₹' . number_format($advance_paid, 2) . ' (Received)
                            </td>
                        </tr>
                        <tr style="background: #fafafa;">
                            <td style="padding: 12px 18px; font-size: 13px; font-weight: 600; color: #64748b; border-top: 1px solid #e2e8f0;">
                                Remaining 60% Balance:
                            </td>
                            <td style="padding: 12px 18px; text-align: right; font-size: 14px; font-weight: 700; color: #334155; border-top: 1px solid #e2e8f0;">
                                ₹' . number_format($rem_balance, 2) . ' (Due after shoot completion)
                            </td>
                        </tr>
                    </table>

                    ' . (!empty($p_wa) ? '
                    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 14px 18px; margin: 20px 0; font-size: 13px; color: #166534;">
                        <strong>Need to coordinate shoot logistics?</strong> You can contact ' . htmlspecialchars($p_name) . ' directly via WhatsApp: 
                        <a href="https://wa.me/' . preg_replace('/[^0-9]/', '', $p_wa) . '" style="color: #059669; font-weight: 800; text-decoration: underline;">Chat on WhatsApp</a>
                    </div>' : '') . '

                    <p class="paragraph" style="font-size: 13px; color: #64748b;">
                        You can view all your booking details, track milestones, and manage payments anytime from your CaptureHub dashboard.
                    </p>';

                    $cust_bookings_url = get_app_base_url() . "/customer/my_bookings.php";
                    $email_content = get_app_email_template("Advance Confirmed | CaptureHub", $mail_heading, $mail_html, "View Booking in Dashboard", $cust_bookings_url);
                    try {
                        @send_app_mail($c_email, $c_name, $mail_subj, $email_content);
                    } catch (\Throwable $t) {}

                    $message .= " A confirmation email has been sent to client " . htmlspecialchars($c_name) . " (" . htmlspecialchars($c_email) . ").";
                }
            }
        } else {
            // Check if already provider_received
            $chk_pay = mysqli_query($conn, "SELECT payment_status FROM payments WHERE booking_id = {$booking_id} AND provider_id = {$provider_id}");
            if ($chk_pay && $cp_row = mysqli_fetch_assoc($chk_pay)) {
                if ($cp_row["payment_status"] === "provider_received" || $cp_row["payment_status"] === "completed") {
                    $message = "Payment for Booking #{$booking_id} is already marked as received.";
                    $message_type = "info";
                } else {
                    $message = "Could not update payment status.";
                    $message_type = "error";
                }
            } else {
                $message = "No payment record found for this booking.";
                $message_type = "error";
            }
        }
        mysqli_stmt_close($pay_upd);
    } elseif ($action === "receive_60_payment") {
        $upd_stmt = mysqli_prepare($conn, "
            UPDATE bookings 
            SET final_payment_status = 'completed', final_received_at = NOW(), status = 'completed'
            WHERE id = ? AND provider_id = ?
        ");
        mysqli_stmt_bind_param($upd_stmt, "ii", $booking_id, $provider_id);
        if (mysqli_stmt_execute($upd_stmt) && mysqli_stmt_affected_rows($upd_stmt) >= 0) {
            @mysqli_query($conn, "UPDATE payments SET payment_status = 'completed', completed_at = NOW() WHERE booking_id = {$booking_id} AND provider_id = {$provider_id}");
            $message = "60% final balance payment confirmed as Received for Booking #{$booking_id}! This booking and service are now 100% completely completed.";
            $message_type = "success";

            // Fetch customer & booking details for 100% Full Payment & Heartfelt Thank You email
            $dt_stmt = mysqli_prepare($conn, "
                SELECT b.id, b.final_price, b.booking_date, s.service_name, s.price AS base_price,
                       cu.name AS customer_name, cu.email AS customer_email,
                       pu.name AS provider_name
                FROM bookings b
                INNER JOIN services s ON b.service_id = s.id
                INNER JOIN users cu ON b.customer_id = cu.id
                INNER JOIN provider_profiles pp ON b.provider_id = pp.id
                INNER JOIN users pu ON pp.user_id = pu.id
                WHERE b.id = ? AND b.provider_id = ?
                LIMIT 1
            ");
            if ($dt_stmt) {
                mysqli_stmt_bind_param($dt_stmt, "ii", $booking_id, $provider_id);
                mysqli_stmt_execute($dt_stmt);
                $info = mysqli_fetch_assoc(mysqli_stmt_get_result($dt_stmt));
                mysqli_stmt_close($dt_stmt);

                if ($info && !empty($info["customer_email"])) {
                    $c_name = $info["customer_name"];
                    $c_email = $info["customer_email"];
                    $p_name = $info["provider_name"];
                    $s_name = $info["service_name"];
                    $total_price = ($info["final_price"] > 0) ? (float)$info["final_price"] : (float)$info["base_price"];

                    $mail_subj = "[CaptureHub] 100% Fully Settled! Thank You for Choosing CaptureHub (Booking #{$booking_id})";
                    $mail_heading = "Payment Fully Settled & Thank You!";
                    $mail_html = '
                    <p class="paragraph">Dear <strong>' . htmlspecialchars($c_name) . '</strong>,</p>
                    <p class="paragraph">
                        We are thrilled to let you know that <strong>' . htmlspecialchars($p_name) . '</strong> has confirmed receipt of your remaining 60% final balance for Booking <strong>#' . $booking_id . ' (' . htmlspecialchars($s_name) . ')</strong>.
                    </p>
                    <p class="paragraph">
                        Your booking is now <strong>100% Fully Paid and Completed</strong>!
                    </p>

                    <!-- SETTLEMENT SUMMARY CARD -->
                    <table width="100%" cellpadding="0" cellspacing="0" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin: 20px 0; overflow: hidden;">
                        <tr>
                            <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; font-size: 12px; color: #64748b; font-weight: 700; text-transform: uppercase;">
                                Settlement Receipt
                            </td>
                            <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; text-align: right; font-size: 12px; color: #166534; font-weight: 800;">
                                Status: 100% Fully Paid
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Service:</td>
                            <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">' . htmlspecialchars($s_name) . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Creative Provider:</td>
                            <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #0f172a;">' . htmlspecialchars($p_name) . '</td>
                        </tr>
                        <tr style="background: #f0fdf4;">
                            <td style="padding: 14px 18px; font-size: 14px; font-weight: 800; color: #166534; border-top: 1px solid #bbf7d0;">
                                Total Amount Paid:
                            </td>
                            <td style="padding: 14px 18px; text-align: right; font-size: 17px; font-weight: 800; color: #166534; border-top: 1px solid #bbf7d0;">
                                ₹' . number_format($total_price, 2) . ' (100% Cleared)
                            </td>
                        </tr>
                    </table>

                    <!-- HEARTFELT THANK YOU MESSAGE -->
                    <div style="background: #faf5ff; border: 1px solid #e9d5ff; border-radius: 8px; padding: 20px; margin: 20px 0; text-align: center;">
                        <div style="font-size: 18px; font-weight: 800; color: #6b21a8; margin-bottom: 8px;">
                            ❤️ Thank You for Trusting CaptureHub!
                        </div>
                        <p style="font-size: 14px; color: #581c87; margin: 0 0 12px 0; line-height: 1.6;">
                            It was an absolute pleasure having you with us. We hope you are delighted with the captured memories and the creative work delivered by ' . htmlspecialchars($p_name) . '.
                        </p>
                        <p style="font-size: 13px; color: #7e22ce; margin: 0;">
                            Please take 30 seconds to rate your experience and leave a review. Your honest review helps fellow clients and supports great creators!
                        </p>
                    </div>';

                    $review_url = get_app_base_url() . "/customer/review.php?booking_id=" . $booking_id;
                    $email_content = get_app_email_template("Thank You from CaptureHub", $mail_heading, $mail_html, "Rate & Review Your Experience", $review_url);
                    try {
                        @send_app_mail($c_email, $c_name, $mail_subj, $email_content);
                    } catch (\Throwable $t) {}

                    $message .= " An official 100% settlement receipt and heartfelt thank-you email with review link has been sent to client " . htmlspecialchars($c_name) . " (" . htmlspecialchars($c_email) . ").";
                }
            }
        } else {
            $message = "Failed to update 60% payment status.";
            $message_type = "error";
        }
        mysqli_stmt_close($upd_stmt);
    }
}

/* =========================================================
   FILTERS & QUERY
========================================================= */
$search = trim($_GET["search"] ?? "");
$status_filter = trim($_GET["status"] ?? "");
$month_filter = trim($_GET["month"] ?? "");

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
        u.name AS customer_name,
        u.email AS customer_email,
        s.service_name,
        s.price,
        s.min_price,
        s.max_price,
        c.name AS category_name,
        pay.id AS payment_id,
        pay.amount AS paid_amount,
        pay.payment_status,
        pay.transaction_reference,
        pay.customer_screenshot,
        pay.customer_paid_at,
        pay.provider_received_at
    FROM bookings b
    INNER JOIN users u ON b.customer_id = u.id
    INNER JOIN services s ON b.service_id = s.id
    LEFT JOIN categories c ON s.category_id = c.id
    LEFT JOIN (
        SELECT p1.*
        FROM payments p1
        INNER JOIN (
            SELECT booking_id, MAX(id) AS max_id
            FROM payments
            GROUP BY booking_id
        ) p2 ON p1.id = p2.max_id
    ) pay ON b.id = pay.booking_id
    WHERE b.provider_id = ?
";

$params = [$provider_id];
$types = "i";

if ($search !== "") {
    $query .= " AND (u.name LIKE ? OR u.email LIKE ? OR s.service_name LIKE ? OR c.name LIKE ? OR b.id LIKE ? OR b.status LIKE ?)";
    $like = "%" . $search . "%";
    $like_id = "%" . $clean_search . "%";
    $like_st = "%" . $status_search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like_id;
    $params[] = $like_st;
    $types .= "ssssss";
}

if ($status_filter !== "" && in_array($status_filter, ["pending", "quote_sent", "accepted", "completed", "rejected", "cancelled"])) {
    $query .= " AND b.status = ?";
    $params[] = $status_filter;
    $types .= "s";
} elseif ($search === "") {
    // Cancelled bookings do not count in general orders list; accessible via Cancelled filter or search
    $query .= " AND b.status != 'cancelled'";
}

if ($month_filter === "current") {
    $query .= " AND MONTH(b.created_at) = MONTH(CURRENT_DATE()) AND YEAR(b.created_at) = YEAR(CURRENT_DATE())";
} elseif (preg_match('/^\d{4}-\d{2}$/', $month_filter)) {
    $parts = explode('-', $month_filter);
    $query .= " AND YEAR(b.created_at) = ? AND MONTH(b.created_at) = ?";
    $params[] = intval($parts[0]);
    $params[] = intval($parts[1]);
    $types .= "ii";
}

$query .= " ORDER BY b.created_at DESC, b.id DESC";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$bookings_res = mysqli_stmt_get_result($stmt);

/* =========================================================
   COLLECT AUTOCOMPLETE SEARCH KEYWORDS
========================================================= */
$sugg_provider_bookings = [];
try {
    $pb_sugg_res = mysqli_query($conn, "
        SELECT DISTINCT 
            b.id,
            b.created_at,
            b.status,
            u.name AS customer_name,
            u.email AS customer_email,
            s.service_name
        FROM bookings b
        INNER JOIN users u ON b.customer_id = u.id
        INNER JOIN services s ON b.service_id = s.id
        WHERE b.provider_id = {$provider_id}
        ORDER BY b.created_at DESC, b.id DESC
    ");
    if ($pb_sugg_res) {
        while ($row = mysqli_fetch_assoc($pb_sugg_res)) {
            if (!empty($row['id'])) {
                $sugg_provider_bookings[] = ['label' => '#' . $row['id'], 'type' => 'Booking ID'];
            }
            if (!empty($row['customer_name'])) {
                $sugg_provider_bookings[] = ['label' => $row['customer_name'], 'type' => 'Customer'];
            }
            if (!empty($row['customer_email'])) {
                $sugg_provider_bookings[] = ['label' => $row['customer_email'], 'type' => 'Email'];
            }
            if (!empty($row['service_name'])) {
                $sugg_provider_bookings[] = ['label' => $row['service_name'], 'type' => 'Service'];
            }
        }
    }
} catch (Throwable $e) {
    // Graceful fallback for suggestions
}
$pb_statuses = ['Pending', 'Quote Sent', 'Accepted', 'Completed', 'Cancelled', 'Rejected'];
foreach ($pb_statuses as $st) {
    $sugg_provider_bookings[] = ['label' => $st, 'type' => 'Status'];
}

/* =========================================================
   METRICS (Cancelled bookings do not count)
========================================================= */
$r_all = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE provider_id = {$provider_id} AND status != 'cancelled'");
$stat_total = ($r_all && $row = mysqli_fetch_assoc($r_all)) ? (int)$row["total"] : 0;

// Pending Work (Accepted bookings where work is remaining)
$r_pend = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE provider_id = {$provider_id} AND status = 'accepted'");
$stat_pending = ($r_pend && $row = mysqli_fetch_assoc($r_pend)) ? (int)$row["total"] : 0;

$r_comp = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE provider_id = {$provider_id} AND status = 'completed'");
$stat_completed = ($r_comp && $row = mysqli_fetch_assoc($r_comp)) ? (int)$row["total"] : 0;

$r_month = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE provider_id = {$provider_id} AND status != 'cancelled' AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
$stat_this_month = ($r_month && $row = mysqli_fetch_assoc($r_month)) ? (int)$row["total"] : 0;

// Dynamic month options
$r_months = mysqli_query($conn, "SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym, DATE_FORMAT(created_at, '%M %Y') AS label FROM bookings WHERE provider_id = {$provider_id} AND created_at IS NOT NULL ORDER BY ym DESC");
$available_months = [];
if ($r_months) {
    while ($m = mysqli_fetch_assoc($r_months)) {
        if (!empty($m["ym"])) {
            $available_months[] = $m;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Bookings | CaptureHub Provider</title>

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

        /* 2X2 METRICS GRID (2 UPPER, 2 DOWN) */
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
        }

        .metric-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.04);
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

        .metric-icon-box .material-symbols-outlined {
            font-size: 28px !important;
        }

        .metric-highlight {
            border-color: #111111;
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

        /* ORDERS CONTAINER */
        .orders-container {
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
            min-height: 250px;
        }

        .order-card:hover {
            transform: translateY(-4px);
            border-color: #111111;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08);
        }

        /* CARD ROW 1: ID, NAME, EMAIL */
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

        .card-client-name {
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .card-client-email {
            font-size: 12px;
            color: #64748b;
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

        /* CARD ROW 2: STATUS */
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
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s ease;
            text-decoration: none;
            white-space: nowrap;
        }

        .card-btn-primary {
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
        }
        .card-btn-primary:hover {
            background: #333333;
        }

        .card-btn-green {
            background: #059669;
            color: #ffffff;
            border: 1px solid #059669;
        }
        .card-btn-green:hover {
            background: #047857;
        }

        .card-btn-emerald {
            background: #10b981;
            color: #ffffff;
            border: 1px solid #10b981;
        }
        .card-btn-emerald:hover {
            background: #059669;
        }

        .card-btn-locked {
            background: #f1f5f9;
            color: #64748b;
            border: 1px dashed #cbd5e1;
            cursor: not-allowed;
            font-size: 11px;
            padding: 6px 10px;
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

        .modal-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 14px 16px;
        }

        .modal-grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .modal-pill {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
        }

        .modal-pill small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }

        .modal-pill strong {
            font-size: 15px;
            color: #0f172a;
        }

        .modal-footer-actions {
            padding-top: 14px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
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
            .metrics-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 16px;
            }
            .orders-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 18px;
                padding: 20px;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 16px;
            }
            .page-header {
                margin-top: 20px;
                margin-bottom: 20px;
            }
            .nav-links, .view-site-btn {
                display: none;
            }
            .mobile-toggle {
                display: inline-flex;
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

        @media (max-width: 650px) {
            .metrics-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }
            .orders-grid {
                grid-template-columns: 1fr;
                gap: 16px;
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

<?php $active_nav = 'bookings'; require_once __DIR__ . '/../includes/header_provider.php'; ?>

<main class="container">

    <div class="page-header">
        <div class="header-top">
            <small>CLIENT RESERVATIONS</small>
            <h1>Manage Incoming Bookings</h1>
        </div>

        <div class="metrics-grid">
            <div class="metric-card">
                <div>
                    <h4>Total Received</h4>
                    <span class="num"><?php echo $stat_total; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">event_note</span>
                </div>
            </div>
            <div class="metric-card <?php echo $stat_pending > 0 ? 'metric-alert' : ''; ?>">
                <div>
                    <h4>Pending Bookings</h4>
                    <span class="num"><?php echo $stat_pending; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">schedule</span>
                </div>
            </div>
            <div class="metric-card">
                <div>
                    <h4>Completed Jobs</h4>
                    <span class="num"><?php echo $stat_completed; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">check_circle</span>
                </div>
            </div>
            <div class="metric-card">
                <div>
                    <h4>Bookings This Month (<?php echo date('M'); ?>)</h4>
                    <span class="num">+<?php echo $stat_this_month; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">trending_up</span>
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

    <div class="table-card">
        <div class="table-header">
            <h3>Orders & Requests (<?php echo mysqli_num_rows($bookings_res); ?>)</h3>

            <form method="GET" class="simple-search-form" style="display:flex; align-items:center; gap:8px; flex:1; max-width:440px;">
                <div class="search-input-wrap" style="flex:1;">
                    <input 
                        type="text" 
                        name="search" 
                        class="simple-search-input" 
                        placeholder="Search by client, service, or #ID..." 
                        value="<?php echo htmlspecialchars($search); ?>"
                        autocomplete="off"
                    >
                </div>
                <button type="submit" class="simple-search-btn">
                    <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">search</span> Search
                </button>
                <?php if ($search !== "" || $status_filter !== "" || $month_filter !== ""): ?>
                    <a href="bookings.php" class="simple-reset-btn" style="font-size:13px; color:var(--text-sub); text-decoration:underline; white-space:nowrap; padding:4px 8px;">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (mysqli_num_rows($bookings_res) > 0): ?>
            <div class="orders-grid">
                <?php while ($b = mysqli_fetch_assoc($bookings_res)): ?>
                    <?php
                    $st = strtolower($b["status"] ?? "pending");
                    $st_class = "status-pending";
                    $st_label = '<span class="material-symbols-outlined icon-status">schedule</span> Pending Review';
                    if ($st === "quote_sent") {
                        $st_class = "status-quote";
                        $st_label = '<span class="material-symbols-outlined icon-status">chat</span> Quote Sent';
                    } elseif ($st === "accepted") {
                        $st_class = "status-accepted";
                        $st_label = (($b["payment_status"] ?? "") === "provider_received" || ($b["payment_status"] ?? "") === "completed") ? '<span class="material-symbols-outlined icon-status">celebration</span> Final Booked' : '<span class="material-symbols-outlined icon-status">schedule</span> Advance Pending';
                    } elseif ($st === "completed") {
                        $st_class = "status-completed";
                        $st_label = '<span class="material-symbols-outlined icon-status">check_circle</span> Completed';
                    } elseif ($st === "cancelled" || $st === "rejected") {
                        $st_class = "status-cancelled";
                        $st_label = '<span class="material-symbols-outlined icon-status">cancel</span> Declined';
                    } else {
                        $st_label = ucfirst($st);
                    }

                    $bMin = !empty($b["min_price"]) ? (float)$b["min_price"] : (float)$b["price"];
                    $bMax = !empty($b["max_price"]) ? (float)$b["max_price"] : $bMin;
                    $priceRange = ($bMin != $bMax && $bMax > $bMin) ? "₹" . number_format($bMin, 0) . " - ₹" . number_format($bMax, 0) : "₹" . number_format($bMin, 0);

                    $finalP = !empty($b["final_price"]) ? (float)$b["final_price"] : 0;
                    $budgetP = !empty($b["customer_budget"]) ? (float)$b["customer_budget"] : 0;
                    $effective_price = ($finalP > 0) ? $finalP : ((float)$b["price"] > 0 ? (float)$b["price"] : $bMin);
                    $adv_40 = round($effective_price * 0.40, 2);
                    $bal_due = max(0, $effective_price - $adv_40);

                    $eventDate = !empty($b["booking_date"]) ? date("M d, Y", strtotime($b["booking_date"])) : "TBD";
                    $createdAt = !empty($b["created_at"]) ? date("M d, Y h:i A", strtotime($b["created_at"])) : "";

                    $pay_status = $b["payment_status"] ?? "";
                    $pay_ref = $b["transaction_reference"] ?? "";
                    $pay_date = !empty($b["customer_paid_at"]) ? date("M d, Y h:i A", strtotime($b["customer_paid_at"])) : "";
                    $rec_date = !empty($b["provider_received_at"]) ? date("M d, Y h:i A", strtotime($b["provider_received_at"])) : "";

                    $bDate = $b["booking_date"] ?? "";
                    $todayStr = date('Y-m-d');
                    $canComplete = ($st === 'accepted') && (empty($bDate) || ($bDate <= $todayStr));

                    $modalPayload = [
                        'id' => (int)$b['id'],
                        'status' => $st,
                        'status_label' => $st_label,
                        'status_class' => $st_class,
                        'customer_name' => $b['customer_name'] ?? '',
                        'customer_email' => $b['customer_email'] ?? '',
                        'service_name' => $b['service_name'] ?? '',
                        'category_name' => $b['category_name'] ?? 'General',
                        'event_date' => $eventDate,
                        'created_at' => $createdAt,
                        'price_text' => ($finalP > 0) ? '₹' . number_format($finalP, 0) : $priceRange,
                        'final_price' => $finalP,
                        'budget_price' => $budgetP,
                        'base_price' => $bMin,
                        'advance_40' => $adv_40,
                        'balance_due' => $bal_due,
                        'work_description' => $b['work_description'] ?? '',
                        'message' => $b['message'] ?? '',
                        'pay_status' => $pay_status,
                        'pay_ref' => $pay_ref,
                        'pay_date' => $pay_date,
                        'can_complete' => $canComplete,
                        'final_payment_status' => $b['final_payment_status'] ?? 'pending',
                        'final_paid_at' => !empty($b['final_paid_at']) ? date("M d, Y h:i A", strtotime($b['final_paid_at'])) : '',
                        'final_received_at' => !empty($b['final_received_at']) ? date("M d, Y h:i A", strtotime($b['final_received_at'])) : ''
                    ];
                    $jsonModal = htmlspecialchars(json_encode($modalPayload), ENT_QUOTES, 'UTF-8');
                    ?>

                    <div class="order-card" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                        <!-- ROW 1: ID, DATE, NAME, EMAIL, SERVICE -->
                        <div class="card-row-top">
                            <div class="card-header-meta">
                                <span class="card-id-badge">#<?php echo (int)$b["id"]; ?></span>
                                <span class="card-event-date"><span class="material-symbols-outlined icon-xs">calendar_month</span> <?php echo htmlspecialchars($eventDate); ?></span>
                            </div>
                            <div class="card-client-name" title="<?php echo htmlspecialchars($b["customer_name"]); ?>">
                                <?php echo htmlspecialchars($b["customer_name"]); ?>
                            </div>
                            <div class="card-client-email" title="<?php echo htmlspecialchars($b["customer_email"]); ?>">
                                <?php echo htmlspecialchars($b["customer_email"]); ?>
                            </div>
                            <div class="card-service-title" title="<?php echo htmlspecialchars($b["service_name"]); ?>">
                                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">work</span> <?php echo htmlspecialchars($b["service_name"]); ?>
                            </div>
                        </div>

                        <!-- ROW 2: STATUS & PAYMENT BADGES -->
                        <div class="card-row-status">
                            <span class="status-badge <?php echo $st_class; ?>">
                                <?php echo $st_label; ?>
                            </span>

                            <?php if ($st === "completed"): ?>
                                <?php if (($b["final_payment_status"] ?? "") === "customer_paid"): ?>
                                    <span class="pay-chip pay-chip-pending" style="color:#047857; background:#dcfce7; border-color:#86efac;"><span class="material-symbols-outlined icon-chip">credit_card</span> 60% Paid by Client</span>
                                <?php elseif (($b["final_payment_status"] ?? "") === "completed"): ?>
                                    <span class="pay-chip pay-chip-confirmed"><span class="material-symbols-outlined icon-chip">check_circle</span> 100% Fully Settled</span>
                                <?php else: ?>
                                    <span class="pay-chip pay-chip-pending" style="color:#991b1b; background:#fee2e2; border-color:#fecaca;"><span class="material-symbols-outlined icon-chip">schedule</span> 60% Balance Due</span>
                                <?php endif; ?>
                            <?php elseif ($pay_status === "provider_received" || $pay_status === "completed"): ?>
                                <span class="pay-chip pay-chip-confirmed"><span class="material-symbols-outlined icon-chip">check_circle</span> 40% Confirmed</span>
                            <?php elseif ($pay_status === "customer_paid"): ?>
                                <span class="pay-chip pay-chip-pending"><span class="material-symbols-outlined icon-chip">credit_card</span> 40% Paid</span>
                            <?php elseif ($st === "accepted"): ?>
                                <span class="pay-chip pay-chip-pending" style="color:#d97706; background:#fffbeb; border-color:#fef3c7;"><span class="material-symbols-outlined icon-chip">schedule</span> Dep. Due</span>
                            <?php endif; ?>
                        </div>

                        <!-- ROW 3: FINAL PRICE & ACTION -->
                        <div class="card-row-bottom">
                            <div class="card-price-wrap">
                                <small><?php echo ($finalP > 0) ? 'Final Price' : 'Package Price'; ?></small>
                                <div class="price-val">
                                    <?php echo ($finalP > 0) ? '₹' . number_format($finalP, 0) : htmlspecialchars($priceRange); ?>
                                </div>
                            </div>

                            <div class="card-actions-wrap" onclick="event.stopPropagation()">
                                <?php if ($st === "pending"): ?>
                                    <button type="button" class="card-btn card-btn-primary" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                                        Send Quote →
                                    </button>
                                <?php elseif ($st === "quote_sent"): ?>
                                    <button type="button" class="card-btn card-btn-outline" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">chat</span> Quote Sent
                                    </button>
                                <?php elseif ($st === "accepted" && $pay_status === "customer_paid"): ?>
                                    <a href="bookings.php?action=receive_payment&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-green" onclick="return confirm('Confirm that 40% advance (₹<?php echo number_format($adv_40, 0); ?>) has been received? This will mark the service as Final Booked.');">
                                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> Payment
                                    </a>
                                <?php elseif ($st === "accepted"): ?>
                                    <?php if ($canComplete): ?>
                                        <a href="bookings.php?action=complete&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-emerald" onclick="return confirm('Confirm that shoot work has been completed?');">
                                            <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> Complete
                                        </a>
                                    <?php else: ?>
                                        <span class="card-btn card-btn-locked" title="Work completion unlocks on or after <?php echo htmlspecialchars($eventDate); ?>">
                                            <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">lock</span> Complete
                                        </span>
                                    <?php endif; ?>
                                <?php elseif ($st === "completed" && ($b["final_payment_status"] ?? "") === "customer_paid"): ?>
                                    <a href="bookings.php?action=receive_60_payment&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-green" onclick="return confirm('Confirm that 60% balance (₹<?php echo number_format($bal_due, 0); ?>) has been received? This will mark the booking and service completely completed.');">
                                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> 60% Received
                                    </a>
                                <?php elseif ($st === "completed" && ($b["final_payment_status"] ?? "") === "pending"): ?>
                                    <a href="bookings.php?action=receive_60_payment&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-outline" style="border-color:#059669; color:#059669;" onclick="return confirm('Confirm that 60% balance (₹<?php echo number_format($bal_due, 0); ?>) has been received?');">
                                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> 60% Received
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="card-btn card-btn-outline" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                                        Details <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">arrow_outward</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 60px 20px; color: #64748b;">
                <div style="font-size: 36px; margin-bottom: 10px;"><span class="material-symbols-outlined" style="font-size:48px;">assignment</span></div>
                <h4 style="font-size: 16px; font-weight: 700; color: #1e293b; margin-bottom: 4px;">No Bookings Found</h4>
                <p style="font-size: 13px;">There are currently no booking orders or requests matching your filters.</p>
            </div>
        <?php endif; ?>
    </div>

    </main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<!-- SQUARE FRAME POP-UP MODAL -->
    <div class="booking-modal-overlay" id="bookingModalOverlay" data-lenis-prevent onclick="closeBookingModal(event)">
        <div class="booking-modal-frame" data-lenis-prevent onclick="event.stopPropagation()">
            <div class="modal-frame-head">
                <button type="button" class="modal-close-btn" onclick="closeBookingModal()" aria-label="Close modal"><span class="material-symbols-outlined icon-sm">close</span></button>
                <div style="display:flex; align-items:center; gap:10px;">
                    <h3 style="margin:0; font-size:17px; font-weight:800; color:#0f172a;">
                        Booking <span id="mBookingId" style="color:#2563eb;">#000</span>
                    </h3>
                    <span id="mStatusBadge" class="status-badge">Pending</span>
                </div>
            </div>

            <div class="modal-frame-body" id="mFrameBody" data-lenis-prevent>
                <!-- Client & Service 2-col Grid -->
                <div class="modal-grid-2">
                    <div class="modal-pill">
                        <small>Client Name</small>
                        <strong id="mClientName">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Client Email</small>
                        <strong id="mClientEmail" style="font-size:13px; word-break:break-all;">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Service Package</small>
                        <strong id="mServiceName">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Event Shoot Date</small>
                        <strong id="mEventDate">—</strong>
                    </div>
                </div>

                <!-- Work Description / Client Message -->
                <div class="modal-box" id="mWorkBox">
                    <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#64748b; margin-bottom:6px;">
                        Work Details & Client Request
                    </div>
                    <div id="mBudgetWrap" style="display:none; font-size:12px; font-weight:700; color:#065f46; margin-bottom:8px; background:#ecfdf5; padding:6px 10px; border-radius:6px; border:1px solid #a7f3d0;">
                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">payments</span> Client Budget: ₹<span id="mBudget">0</span>
                    </div>
                    <div id="mWorkDesc" style="font-size:13px; color:#334155; line-height:1.5; white-space:pre-wrap;">
                        —
                    </div>
                </div>

                <!-- Price & Settlement Breakdown -->
                <div class="modal-box">
                    <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#64748b; margin-bottom:10px;">
                        Financial & Advance Deposit Breakdown
                    </div>
                    <div class="modal-grid-2">
                        <div class="modal-pill">
                            <small>Total / Quoted Price</small>
                            <strong id="mFinalPrice" style="color:#0f172a;">₹0</strong>
                        </div>
                        <div class="modal-pill">
                            <small>40% Required Advance</small>
                            <strong id="mAdvPrice" style="color:#2563eb;">₹0</strong>
                        </div>
                        <div class="modal-pill">
                            <small>Balance Due on Shoot</small>
                            <strong id="mBalPrice" style="color:#059669;">₹0</strong>
                        </div>
                        <div class="modal-pill">
                            <small>Payment Status</small>
                            <strong id="mPayStatus" style="font-size:13px;">—</strong>
                        </div>
                    </div>
                    <div id="mPayDetails" style="display:none; margin-top:10px; font-size:11px; color:#475569; background:#ffffff; border:1px solid #e2e8f0; border-radius:6px; padding:8px 12px; line-height:1.4;">
                    </div>
                </div>
            </div>

            <!-- PINNED ACTION FOOTER: ALWAYS VISIBLE WITHOUT SCROLLING -->
            <div class="modal-frame-foot" id="mFooterActions">
            </div>
        </div>
    </div>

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
                // If cursor is anywhere on the card (header, buttons, padding), scroll the card body!
                if (!modalBody.contains(e.target)) {
                    e.preventDefault();
                    modalBody.scrollTop += e.deltaY;
                }
            }, { passive: false });
        }
    });

    // SQUARE FRAME MODAL LOGIC
    function openBookingModal(data) {
        if (!data) return;
        document.getElementById('mBookingId').innerText = '#' + data.id;
        
        // Status Badge
        const statusBadge = document.getElementById('mStatusBadge');
        statusBadge.className = 'status-badge ' + (data.status_class || '');
        statusBadge.innerHTML = data.status_label || data.status;

        // Client & Service
        document.getElementById('mClientName').innerText = data.customer_name || '—';
        document.getElementById('mClientEmail').innerText = data.customer_email || '—';
        document.getElementById('mServiceName').innerText = data.service_name || '—';
        document.getElementById('mEventDate').innerText = data.event_date || 'TBD';

        // Work Details & Budget
        const budgetWrap = document.getElementById('mBudgetWrap');
        if (data.budget_price && parseFloat(data.budget_price) > 0) {
            budgetWrap.style.display = 'block';
            document.getElementById('mBudget').innerText = Number(data.budget_price).toLocaleString();
        } else {
            budgetWrap.style.display = 'none';
        }

        const workDesc = document.getElementById('mWorkDesc');
        if (data.work_description && data.work_description.trim() !== '') {
            workDesc.innerText = data.work_description;
        } else if (data.message && data.message.trim() !== '') {
            workDesc.innerText = data.message;
        } else {
            workDesc.innerText = 'No special client note provided.';
        }

        // Financial Breakdown
        document.getElementById('mFinalPrice').innerText = data.price_text || '₹0';
        document.getElementById('mAdvPrice').innerText = '₹' + Number(data.advance_40 || 0).toLocaleString();
        document.getElementById('mBalPrice').innerText = '₹' + Number(data.balance_due || 0).toLocaleString();
        
        // Payment Status
        const payStatusEl = document.getElementById('mPayStatus');
        const payDetailsEl = document.getElementById('mPayDetails');
        if (data.pay_status === 'provider_received' || data.pay_status === 'completed') {
            payStatusEl.innerHTML = '<span style="color:#047857; font-weight:700;"><span class="material-symbols-outlined icon-chip">check_circle</span> 40% Confirmed</span>';
            payDetailsEl.style.display = 'block';
            payDetailsEl.innerHTML = '<strong>Advance Settlement:</strong> 40% deposit received. Remaining 60% balance payable upon shoot delivery.';
        } else if (data.pay_status === 'customer_paid') {
            payStatusEl.innerHTML = '<span style="color:#1d4ed8; font-weight:700;"><span class="material-symbols-outlined icon-chip">credit_card</span> Client Paid</span>';
            payDetailsEl.style.display = 'block';
            payDetailsEl.innerHTML = '<strong>Client Submitted:</strong> ' + (data.pay_date || 'Recently') + (data.pay_ref ? ' • Ref: ' + data.pay_ref : '');
        } else if (data.status === 'accepted') {
            payStatusEl.innerHTML = '<span style="color:#d97706; font-weight:700;"><span class="material-symbols-outlined icon-chip">schedule</span> Awaiting Advance</span>';
            payDetailsEl.style.display = 'block';
            payDetailsEl.innerHTML = 'Waiting for client to pay 40% advance deposit.';
        } else {
            payStatusEl.innerHTML = '<span style="color:#64748b;">—</span>';
            payDetailsEl.style.display = 'none';
        }

        // Action Buttons in Modal
        const footerActions = document.getElementById('mFooterActions');
        let actionsHtml = '';

        if (data.status === 'pending') {
            const defaultQuote = (data.budget_price && parseFloat(data.budget_price) > 0) ? Math.round(data.budget_price) : Math.round(data.base_price || 0);
            actionsHtml = `
                <form method="POST" action="bookings.php?action=send_quote&id=${data.id}" style="display:contents;">
                    <div style="grid-column:1/-1; width:100%; display:flex; align-items:center; gap:8px;">
                        <label style="font-size:12px; font-weight:700; color:#334155; white-space:nowrap;">Set Final Quote: ₹</label>
                        <input type="number" name="final_price" min="1" step="any" value="${defaultQuote}" required style="flex:1; padding:10px 12px; border:1px solid var(--border-color); border-radius:8px; font-size:13px; font-weight:700; min-height:44px; box-sizing:border-box;">
                    </div>
                    <button type="submit" class="card-btn card-btn-primary" style="width:100%; min-height:44px;" onclick="return confirm('Send final quote to client?');">Send Final Price →</button>
                    <a href="bookings.php?action=decline&id=${data.id}" class="card-btn card-btn-outline" style="color:#dc2626; border-color:#fca5a5; width:100%; min-height:44px;" onclick="return confirm('Decline this booking request?');">Decline Request</a>
                </form>
            `;
        } else if (data.status === 'quote_sent') {
            actionsHtml = `
                <a href="bookings.php?action=decline&id=${data.id}" class="card-btn card-btn-outline" style="grid-column:1/-1; width:100%; min-height:44px; color:#dc2626; border-color:#fca5a5;" onclick="return confirm('Withdraw this quote?');">Withdraw Quote</a>
            `;
        } else if (data.status === 'accepted' && data.pay_status === 'customer_paid') {
            actionsHtml = `
                <a href="bookings.php?action=receive_payment&id=${data.id}" class="card-btn card-btn-green" style="grid-column:1/-1; width:100%; min-height:44px;" onclick="return confirm('Confirm that 40% advance has been received?');"><span class="material-symbols-outlined icon-xs">check_circle</span> Confirm 40% Payment Received</a>
            `;
        } else if (data.status === 'accepted') {
            if (data.can_complete) {
                actionsHtml = `
                    <a href="bookings.php?action=complete&id=${data.id}" class="card-btn card-btn-emerald" style="grid-column:1/-1; width:100%; min-height:44px;" onclick="return confirm('Confirm that shoot work has been completed?');"><span class="material-symbols-outlined icon-xs">check_circle</span> Mark Work Completed</a>
                `;
            } else {
                actionsHtml = `
                    <span class="card-btn card-btn-locked" style="grid-column:1/-1; width:100%; min-height:44px;" title="Unlocks on or after shoot date"><span class="material-symbols-outlined icon-xs">lock</span> Work Completed (Unlocks on ${data.event_date})</span>
                `;
            }
        } else if (data.status === 'completed') {
            if (data.final_payment_status === 'customer_paid') {
                actionsHtml = `
                    <a href="bookings.php?action=receive_60_payment&id=${data.id}" class="card-btn card-btn-green" style="grid-column:1/-1; width:100%; min-height:44px;" onclick="return confirm('Confirm that 60% balance (₹' + Number(data.balance_due || 0).toLocaleString() + ') has been received? This will mark the booking 100% completed.');"><span class="material-symbols-outlined icon-xs">check_circle</span> I Received 60% Balance Payment</a>
                `;
            } else if (data.final_payment_status === 'completed') {
                actionsHtml = `
                    <div style="grid-column:1/-1; width:100%; text-align:center; font-size:13px; color:#047857; font-weight:700; display:inline-flex; align-items:center; justify-content:center; gap:4px; min-height:44px;">
                        <span class="material-symbols-outlined icon-xs">check_circle</span> 100% Fully Settled & Completed
                    </div>
                `;
            } else {
                actionsHtml = `
                    <a href="bookings.php?action=receive_60_payment&id=${data.id}" class="card-btn card-btn-outline" style="grid-column:1/-1; width:100%; min-height:44px; border-color:#059669; color:#059669;" onclick="return confirm('Confirm that 60% balance (₹' + Number(data.balance_due || 0).toLocaleString() + ') has been received?');"><span class="material-symbols-outlined icon-xs">check_circle</span> I Received 60% Payment (₹${Number(data.balance_due || 0).toLocaleString()})</a>
                `;
            }
        } else {
            actionsHtml = ``;
        }

        footerActions.innerHTML = actionsHtml;

        const modal = document.getElementById('bookingModalOverlay');
        modal.classList.add('active');

        // Stop Lenis and lock document scroll
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';

        // Reset scroll position to top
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

        // Resume Lenis and unlock document scroll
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
            suggestions: <?php echo json_encode($sugg_provider_bookings, JSON_UNESCAPED_UNICODE); ?>,
            liveFilterSelector: '.order-card'
        });
    });
</script>

</body>
</html>