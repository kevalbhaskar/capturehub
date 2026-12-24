<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . "/../config/database.php";

header("Content-Type: application/json; charset=UTF-8");

// Authentication check: Admin only
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    echo json_encode(["success" => false, "error" => "Unauthorized access."]);
    exit;
}

$action = trim($_POST["action"] ?? $_GET["action"] ?? "get_details");

/* =========================================================
   ACTION: GET USER DETAILS & BOOKINGS
========================================================= */
if ($action === "get_details" || $action === "get_user_full_details") {
    $user_id = intval($_GET["id"] ?? $_POST["id"] ?? $_GET["user_id"] ?? $_POST["user_id"] ?? 0);
    if ($user_id <= 0) {
        echo json_encode(["success" => false, "error" => "Invalid User ID."]);
        exit;
    }

    // Check if plain_password column exists
    $has_plain_col = false;
    $col_check = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'plain_password'");
    if ($col_check && mysqli_num_rows($col_check) > 0) {
        $has_plain_col = true;
    }

    if ($has_plain_col) {
        $stmt = mysqli_prepare($conn, "SELECT id, name, email, password, plain_password, role, status, created_at FROM users WHERE id = ?");
    } else {
        $stmt = mysqli_prepare($conn, "SELECT id, name, email, password, role, status, created_at FROM users WHERE id = ?");
    }

    if (!$stmt) {
        echo json_encode(["success" => false, "error" => "Database query failed."]);
        exit;
    }

    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$user) {
        echo json_encode(["success" => false, "error" => "User account not found."]);
        exit;
    }

    $has_plain = !empty($user["plain_password"]);
    $plain_pwd = $has_plain ? $user["plain_password"] : "";
    $hash_pwd = $user["password"] ?? "";

    // Provider profile details if role is provider
    $provider_profile = null;
    if ($user["role"] === "provider") {
        $pp_stmt = mysqli_prepare($conn, "SELECT id, profession, bio, location, experience, whatsapp_number, upi_id FROM provider_profiles WHERE user_id = ?");
        if ($pp_stmt) {
            mysqli_stmt_bind_param($pp_stmt, "i", $user_id);
            mysqli_stmt_execute($pp_stmt);
            $provider_profile = mysqli_fetch_assoc(mysqli_stmt_get_result($pp_stmt));
            mysqli_stmt_close($pp_stmt);
        }
    }

    // Fetch Bookings based on role
    $bookings = [];
    $stats = [
        "total" => 0,
        "pending" => 0,
        "quote_sent" => 0,
        "accepted" => 0,
        "completed" => 0,
        "cancelled" => 0,
        "rejected" => 0
    ];

    if ($user["role"] === "customer") {
        // Bookings placed by this customer
        $b_sql = "
            SELECT 
                b.id,
                b.booking_date,
                b.status,
                b.message,
                b.customer_budget,
                b.work_description,
                b.final_price,
                b.final_payment_status,
                b.created_at,
                pay.payment_status AS advance_payment_status,
                pay.amount AS advance_amount,
                s.service_name,
                s.price,
                provider_users.name AS counterpart_name,
                provider_users.email AS counterpart_email
            FROM bookings b
            INNER JOIN services s ON b.service_id = s.id
            INNER JOIN provider_profiles pp ON b.provider_id = pp.id
            INNER JOIN users provider_users ON pp.user_id = provider_users.id
            LEFT JOIN (
                SELECT p1.booking_id, p1.payment_status, p1.amount
                FROM payments p1
                INNER JOIN (
                    SELECT booking_id, MAX(id) AS max_id
                    FROM payments
                    GROUP BY booking_id
                ) p2 ON p1.id = p2.max_id
            ) pay ON b.id = pay.booking_id
            WHERE b.customer_id = ?
            ORDER BY b.created_at DESC, b.id DESC
        ";
        $b_stmt = mysqli_prepare($conn, $b_sql);
        if ($b_stmt) {
            mysqli_stmt_bind_param($b_stmt, "i", $user_id);
            mysqli_stmt_execute($b_stmt);
            $b_res = mysqli_stmt_get_result($b_stmt);
            while ($row = mysqli_fetch_assoc($b_res)) {
                $bookings[] = $row;
                $st = strtolower($row["status"] ?? "");
                $stats["total"]++;
                if (isset($stats[$st])) {
                    $stats[$st]++;
                }
            }
            mysqli_stmt_close($b_stmt);
        }
    } elseif ($user["role"] === "provider") {
        // Bookings received by this provider
        $b_sql = "
            SELECT 
                b.id,
                b.booking_date,
                b.status,
                b.message,
                b.customer_budget,
                b.work_description,
                b.final_price,
                b.final_payment_status,
                b.created_at,
                pay.payment_status AS advance_payment_status,
                pay.amount AS advance_amount,
                s.service_name,
                s.price,
                customer_users.name AS counterpart_name,
                customer_users.email AS counterpart_email
            FROM bookings b
            INNER JOIN services s ON b.service_id = s.id
            INNER JOIN provider_profiles pp ON b.provider_id = pp.id
            INNER JOIN users customer_users ON b.customer_id = customer_users.id
            LEFT JOIN (
                SELECT p1.booking_id, p1.payment_status, p1.amount
                FROM payments p1
                INNER JOIN (
                    SELECT booking_id, MAX(id) AS max_id
                    FROM payments
                    GROUP BY booking_id
                ) p2 ON p1.id = p2.max_id
            ) pay ON b.id = pay.booking_id
            WHERE pp.user_id = ?
            ORDER BY b.created_at DESC, b.id DESC
        ";
        $b_stmt = mysqli_prepare($conn, $b_sql);
        if ($b_stmt) {
            mysqli_stmt_bind_param($b_stmt, "i", $user_id);
            mysqli_stmt_execute($b_stmt);
            $b_res = mysqli_stmt_get_result($b_stmt);
            while ($row = mysqli_fetch_assoc($b_res)) {
                $bookings[] = $row;
                $st = strtolower($row["status"] ?? "");
                $stats["total"]++;
                if (isset($stats[$st])) {
                    $stats[$st]++;
                }
            }
            mysqli_stmt_close($b_stmt);
        }
    }

    echo json_encode([
        "success" => true,
        "user" => [
            "id" => (int)$user["id"],
            "name" => $user["name"],
            "email" => $user["email"],
            "role" => $user["role"],
            "status" => $user["status"],
            "created_at" => !empty($user["created_at"]) ? date("M d, Y - h:i A", strtotime($user["created_at"])) : "N/A",
            "has_plain" => $has_plain,
            "plain_password" => $plain_pwd,
            "password_hash" => $hash_pwd
        ],
        "provider_profile" => $provider_profile,
        "bookings" => $bookings,
        "stats" => $stats
    ]);
    exit;
}

echo json_encode(["success" => false, "error" => "Invalid action requested."]);
exit;
